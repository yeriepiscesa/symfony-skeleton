const assert = require('node:assert/strict');
const { randomBytes } = require('node:crypto');
const { spawn, execFileSync } = require('node:child_process');
const { mkdtempSync, rmSync } = require('node:fs');
const { tmpdir } = require('node:os');
const { join } = require('node:path');
const { chromium } = require('playwright');

async function test() {
    const temp = mkdtempSync(join(tmpdir(), 'sim-auth-'));
    const secret = () => randomBytes(24).toString('hex');
    const env = { ...process.env, APP_ENV: 'test', APP_SECRET: secret(), DATABASE_URL: 'sqlite:///' + temp + '/test.db' };
    const consoleCommand = (name, input) => execFileSync('php', ['-d', 'variables_order=EGPCS', 'bin/console', name], { env, input, stdio: ['pipe', 'pipe', 'inherit'] });
    const password = secret(), next = secret();
    let server, browser, page;
    try {
        consoleCommand('doctrine:schema:create');
        execFileSync('php', ['-r', `
            $db = new PDO('sqlite:'.preg_replace('#^sqlite:///#', '', getenv('DATABASE_URL')));
            $db->exec("INSERT INTO profile_sets (code, target, label, position, active) VALUES
                ('personal', 'user', '{\\"en\\":\\"Personal\\",\\"id\\":\\"Pribadi\\"}', 10, 1),
                ('company', 'company_entity', '{\\"en\\":\\"Company\\",\\"id\\":\\"Perusahaan\\"}', 10, 1)");
            $db->exec("INSERT INTO profile_fields (code, type, widget, formatter, label, help, owner_access, required, position, active, settings, profile_set_id) VALUES
                ('note', 'text', 'text', 'plain', '{\\"en\\":\\"Note\\",\\"id\\":\\"Catatan\\"}', '{}', 'edit', 0, 10, 1, '{}', 1),
                ('photo', 'image', 'file', 'image', '{\\"en\\":\\"Photo\\",\\"id\\":\\"Foto\\"}', '{}', 'edit', 0, 20, 1, '{}', 1),
                ('bio', 'text', 'text', 'plain', '{\\"en\\":\\"Bio\\",\\"id\\":\\"Bio\\"}', '{}', 'read', 0, 30, 1, '{}', 1),
                ('secret', 'text', 'text', 'plain', '{\\"en\\":\\"Secret\\",\\"id\\":\\"Rahasia\\"}', '{}', 'hidden', 0, 40, 1, '{}', 1),
                ('region', 'region', 'region', 'label', '{\\"en\\":\\"Region\\",\\"id\\":\\"Wilayah\\"}', '{}', 'edit', 0, 50, 1, '{}', 1),
                ('address', 'text', 'textarea', 'lines', '{\\"en\\":\\"Address\\",\\"id\\":\\"Alamat\\"}', '{}', 'hidden', 0, 10, 1, '{}', 2),
                ('npwp', 'text', 'text', 'plain', '{\\"en\\":\\"NPWP\\",\\"id\\":\\"NPWP\\"}', '{}', 'hidden', 0, 20, 1, '{}', 2),
                ('photo', 'image', 'file', 'image', '{\\"en\\":\\"Photo\\",\\"id\\":\\"Foto\\"}', '{}', 'hidden', 0, 30, 1, '{}', 2)");
        `], { env, stdio: ['ignore', 'pipe', 'inherit'] });
        consoleCommand('app:create-admin', ['manager', 'manager@example.org', 'Test', 'Manager', password, password, ''].join('\n'));
        server = spawn('php', ['-d', 'variables_order=EGPCS', '-S', '127.0.0.1:18767', '-t', 'public'], { env, stdio: 'ignore' });
        browser = await chromium.launch({ channel: 'chrome' });
        assert.equal(server.exitCode, null);
        const baseURL = 'http://127.0.0.1:18767';
        page = await browser.newPage({ baseURL, viewport: { width: 1440, height: 900 } });
        page.setDefaultTimeout(4000);
        const visit = async (path, expected = 200) => {
            const response = await page.goto(path, { waitUntil: expected === 403 ? 'domcontentloaded' : 'load', timeout: 15000 });
            assert.equal(response.status(), expected, path.split("?")[0]);
        };
        const body = () => page.locator('body').innerText();
        const fill = (name, value) => page.locator('[name="' + name + '"]').fill(value);
        const assertTwoColumns = async (first, second) => {
            const left = await page.locator(first).boundingBox();
            const right = await page.locator(second).boundingBox();
            assert.ok(left.x + left.width <= right.x);
            assert.ok(Math.abs(left.y - right.y) < 1);
            assert.ok(Math.abs(left.width - right.width) < 1);
        };
        const submit = async selector => {
            await Promise.all([page.waitForNavigation(), page.locator(selector || 'form button[type=submit]').first().click()]);
        };
        const login = async (id, pass) => {
            await fill('_username', id);
            await fill('_password', pass);
            await submit();
        };
        const logout = async () => {
            const link = page.locator('a[href*="/logout"]').first();
            await visit(await link.getAttribute('href'));
            assert.equal(new URL(page.url()).pathname, '/login');
        };
        await visit('/admin');
        assert.match(await body(), /Username or email/);
        await visit('/profiles/user/1/fields/personal.photo/photo');
        assert.equal(new URL(page.url()).pathname, '/login');
        await visit('/profiles/company_entity/1/fields/company.region/regions');
        assert.equal(new URL(page.url()).pathname, '/login');
        const stylesheet = page.locator('link[rel="stylesheet"][href^="/css/"]');
        const loginTheme = await stylesheet.getAttribute('href');
        const checkTheme = async () => {
            assert.equal(await stylesheet.getAttribute('href'), loginTheme);
            if (loginTheme === '/css/modern-admin.css') {
                const controls = page.locator('form :is(input, select, button):visible');
                const radii = await controls.evaluateAll(nodes => nodes.map(node => getComputedStyle(node).borderRadius));
                assert.deepEqual([...new Set(radii)], ['0px']);
            }
        };
        await checkTheme();
        await submit('a[lang=id]');
        assert.match(await body(), /Nama pengguna atau email/);
        await visit('/login?_locale=fr');
        assert.match(await body(), /Nama pengguna atau email/);
        await page.check('#remember_me');
        await login('manager', password);
        assert.ok((await page.context().cookies()).some(cookie => cookie.name === 'REMEMBERME'));
        assert.match(await body(), /Dasbor Aplikasi/);
        assert.match(await body(), /Manajemen Pengguna/);
        assert.equal(await page.locator('.content-header-title p').innerText(), 'Lihat ringkasan aplikasi.');
        const sidebar = page.locator('.ea-sidebar');
        const sidebarWidth = () => sidebar.evaluate(element => Math.round(element.getBoundingClientRect().width));
        const checkSidebarOverflow = () => sidebar.locator('#main-menu').evaluate(menu => menu.scrollWidth === menu.clientWidth);
        const activeSidebarPath = () => sidebar.locator('[aria-current="page"]').evaluate(link => link.pathname);
        assert.equal(await sidebarWidth(), 230);
        assert.equal(await activeSidebarPath(), '/admin');
        if (loginTheme === '/css/admin.css') {
            await page.setViewportSize({ width: 1920, height: 900 });
            const contentWidth = () => page.locator('.content-wrapper').evaluate(element => element.offsetWidth);
            const contentToggle = page.locator('.ea-layout-toggle-content');
            assert.equal(await contentWidth(), 1440);
            await contentToggle.click();
            assert.equal(await contentToggle.getAttribute('aria-expanded'), 'true');
            await page.reload();
            assert.ok(await contentWidth() > 1440);
            await contentToggle.click();
            assert.equal(await contentToggle.getAttribute('aria-expanded'), 'false');
            await page.reload();
            assert.equal(await contentWidth(), 1440);
            await page.setViewportSize({ width: 1440, height: 900 });

            const account = sidebar.getByRole('button', { name: 'Test Manager' });
            const profileLink = sidebar.getByRole('link', { name: 'Profil saya' });
            await account.click();
            await profileLink.waitFor();
            await page.keyboard.press('Escape');
            await page.locator('.ea-layout-toggle-sidebar').click();
            await page.locator('body.ea-sidebar-width-compact').waitFor();
            assert.ok(await sidebar.locator('.admin-brand-mark').isVisible());
            assert.ok(!await sidebar.locator('.logo-compact').isVisible());
            assert.ok(await page.locator('.navbar-custom-menu .user-details').isVisible());
            await page.locator('.ea-layout-toggle-sidebar').click();
            await page.locator('body.ea-sidebar-width-normal').waitFor();

            await page.setViewportSize({ width: 390, height: 740 });
            await page.locator('#navigation-toggler').click();
            await account.click();
            await profileLink.waitFor();
            await page.keyboard.press('Escape');
            await profileLink.waitFor({ state: 'hidden' });
            await page.keyboard.press('Escape');
            await page.locator('body.ea-mobile-sidebar-visible').waitFor({ state: 'detached' });
            await page.setViewportSize({ width: 1440, height: 900 });
        }
        await page.getByRole('button', { name: 'Aplikasi', exact: true }).click();
        await submit('a[href$="/admin/company-entity"]');
        assert.match(await body(), /Entitas Perusahaan/);
        assert.equal(await activeSidebarPath(), '/admin/company-entity');
        assert.equal(await sidebar.getByRole('button', { name: 'Aplikasi', exact: true }).getAttribute('aria-expanded'), 'true');
        await visit('/admin/profile');
        assert.match(await body(), /Profil saya/);
        await assertTwoColumns('#form_firstName', '#form_lastName');
        await assertTwoColumns('#form_newPassword_first', '#form_newPassword_second');
        await checkTheme();
        await visit('/admin/user?_locale=en');
        assert.equal(await page.locator('.content-header-title p').innerText(), 'Manage user accounts and memberships.');
        assert.match(await body(), /Test\s+Manager/);
        assert.match(await body(), /User Management/);
        await page.getByRole('button', { name: 'Application', exact: true }).click();
        assert.equal(await page.innerText('a[href$="/admin/company-entity"]'), 'Entity');
        await sidebar.locator('.ea-sidebar-item.is-expanded > .ea-sidebar-item-link').last().evaluate(async link => {
            await Promise.all(link.closest('li').getAnimations({ subtree: true }).map(animation => animation.finished));
        });
        assert.ok(await checkSidebarOverflow());
        const jakartaLogin = (await body()).match(/(\d{2})\/(\d{2})\/(\d{4}) (\d{2}:\d{2})/);
        assert.ok(jakartaLogin);
        const [, day, month, year, time] = jakartaLogin;
        const utcLogin = new Date(year + '-' + month + '-' + day + 'T' + time + ':00+07:00')
            .toISOString().slice(0, 16).replace('T', ' ');
        await submit('a[href$="/admin/settings"]');
        assert.match(await body(), /Application Settings/);
        assert.equal(await page.inputValue('#form_application_name'), 'SIM');
        const saveSettings = () => submit('.page-actions button[type=submit][form="settings-form"]');
        const png = { name: 'logo.png', mimeType: 'image/png' };
        await page.setInputFiles('#form_logo', { ...png, buffer: Buffer.from('not an image') });
        await saveSettings();
        assert.ok(await page.locator('#main .invalid-feedback').count());
        const appName = 'SIM & Co <Demo>';
        await fill('form[application_name]', appName);
        await fill('form[sidebar_width]', '300');
        await page.selectOption('#form_timezone', 'UTC');
        await page.selectOption('#form_default_language', 'id');
        await page.selectOption('#form_number_format', '1.234,56');
        await page.selectOption('#form_date_format', 'yyyy-MM-dd');
        await page.setInputFiles('#form_logo', { ...png, buffer: Buffer.from(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', 'base64') });
        await saveSettings();
        assert.match(await body(), /Application settings saved/);
        assert.match(await page.innerText('#saved-formats'), /\d{4}-\d{2}-\d{2} · 1\.234,56/);
        assert.equal(await page.inputValue('#form_timezone'), 'UTC');
        assert.equal(await page.inputValue('#form_sidebar_width'), '300');
        assert.equal(await sidebarWidth(), 300);
        assert.equal((await page.innerText('#header-logo')).trim(), appName);
        const guest = await browser.newPage({ baseURL });
        await guest.goto('/login');
        assert.match(await guest.innerText('body'), /Nama pengguna atau email/);
        assert.equal(await guest.title(), appName);
        assert.ok(await guest.locator('.auth-brand-logo').evaluate(img => img.naturalWidth > 0));
        await guest.close();
        await visit('/admin/user');
        assert.ok((await body()).includes(utcLogin));
        assert.equal(await sidebarWidth(), 300);
        assert.ok(await checkSidebarOverflow());
        await visit('/admin');
        assert.equal(await page.title(), 'Application Dashboard');
        assert.equal((await page.innerText('#header-logo')).trim(), appName);
        await visit('/admin/settings');
        await checkTheme();
        await page.check('#form_remove_logo');
        await fill('form[sidebar_width]', '');
        await page.selectOption('#form_default_language', 'en');
        await saveSettings();
        assert.equal(await page.locator('#header-logo img').count(), 0);
        assert.equal(await sidebarWidth(), 230);
        await visit('/admin/user/1/edit', 403);
        const masters = [
            ['CompanyEntity', 'company-entity', 'Branch', 1],
            ['UserGroup', 'user-group', 'Finance', 1],
            ['UserRole', 'user-role', 'Reviewer', 2],
        ];
        for (const [model, path, name, id] of masters) {
            await visit('/admin/' + path + '/new');
            await fill(model + '[code]', name.toUpperCase());
            await fill(model + '[name]', name);
            if (model === 'UserRole') {
                await fill('UserRole[level]', '1000');
            }
            await submit('button.action-saveAndReturn');
            assert.match(await body(), new RegExp(name));
            assert.match(await page.locator('#flash-messages').innerText(), new RegExp(model.replace(/([a-z])([A-Z])/g, '$1 $2') + ' created'));
            if (model === 'UserRole') assert.match(await body(), /1\.000/);
            await visit('/admin/' + path + '/' + id + '/edit');
            await fill(model + '[name]', name + ' Updated');
            await submit('button.action-saveAndReturn');
            assert.match(await body(), new RegExp(name + ' Updated'));
            assert.match(await page.locator('#flash-messages').innerText(), new RegExp(model.replace(/([a-z])([A-Z])/g, '$1 $2') + ' updated'));
        }
        await visit('/admin/user-role/new?_locale=id');
        assert.equal(await page.locator('.content-header-title p').innerText(), 'Kelola peran pengguna dan pengaturan aksesnya.');
        assert.ok(await page.getByRole('button', { name: 'Kembali ke daftar', exact: true }).isVisible());
        await visit('/admin/user-role/1/edit?_locale=en');
        assert.ok(await page.isDisabled('#UserRole_superadmin'));
        const backToRoles = page.getByRole('button', { name: 'Back to listing', exact: true });
        assert.ok(await backToRoles.locator('.fa-arrow-left').isVisible());
        assert.match(await backToRoles.getAttribute('class'), /\bbtn-outline\b/);
        if (loginTheme === '/css/admin.css') {
            const title = await page.locator('.content-header-title').boundingBox();
            const back = await backToRoles.boundingBox();
            assert.ok(Math.abs(title.y + title.height / 2 - back.y - back.height / 2) < 1);
        }
        await submit('.page-actions a.action-index');
        assert.equal(new URL(page.url()).pathname, '/admin/user-role');
        await visit('/admin/company-entity/new');
        await fill('CompanyEntity[code]', 'BR02');
        await fill('CompanyEntity[name]', 'Second Branch');
        await submit('button.action-saveAndReturn');
        if (loginTheme === '/css/admin.css') {
            await visit('/admin/company-entity?query=Branch&striped=0');
            const tablePanel = page.locator('.datagrid-panel');
            assert.equal(await tablePanel.locator('tbody tr[data-id]').count(), 2);
            const rowBackgrounds = await tablePanel.locator('tbody tr[data-id] td:first-child').evaluateAll(cells =>
                cells.map(cell => getComputedStyle(cell).backgroundColor)
            );
            assert.equal(await page.locator('.datagrid-panel.is-striped').count(), 1);
            assert.equal(new Set(rowBackgrounds).size, 2);
        }
        for (const locale of ['id', 'en']) {
            await visit('/admin/company-entity?_locale=' + locale + '&query=BR02');
            assert.match(await page.innerText('tbody'), /Second Branch/);
            assert.doesNotMatch(await page.innerText('tbody'), /Branch Updated/);
            await visit('/admin/company-entity?query=Updated');
            assert.match(await page.innerText('tbody'), /Branch Updated/);
            assert.doesNotMatch(await page.innerText('tbody'), /Second Branch/);
        }
        await visit('/admin/company-entity/1/edit');
        await fill('CompanyEntity[profile][company][npwp]', '00.01-2');
        await fill('CompanyEntity[profile][company][address]', 'Street');
        await page.setInputFiles('#CompanyEntity_profile_company_photo_file', { name: 'photo.png', mimeType: 'image/png', buffer: Buffer.from(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', 'base64') });
        await submit('button.action-saveAndReturn');
        await visit('/admin/company-entity');
        assert.doesNotMatch(await page.innerText('tbody'), /00012|00\.01-2/);
        await visit('/admin/company-entity?query=00012');
        assert.doesNotMatch(await page.innerText('tbody'), /Branch Updated/);
        await page.locator('form[name=npwp_search]').evaluate(form => { form.noValidate = true; });
        await fill('npwp_search[npwp]', '');
        await submit('form[name=npwp_search] button[type=submit]');
        assert.match(await page.locator('#flash-messages').innerText(), /Enter an NPWP|Masukkan NPWP/);
        await fill('npwp_search[npwp]', '00.01-2');
        await submit('form[name=npwp_search] button[type=submit]');
        assert.match(page.url(), /\/admin\/company-entity\/1\/edit/);
        assert.equal(await page.inputValue('#CompanyEntity_profile_company_npwp'), '00012');
        await visit('/admin/company-entity?_locale=id');
        assert.match(await body(), /Cari NPWP/);
        await visit('/admin/company-entity?_locale=en');
        await visit('/admin/company-entity/2/edit');
        await fill('CompanyEntity[profile][company][npwp]', '00012');
        await submit('button.action-saveAndReturn');
        assert.match(await body(), /This NPWP is already in use|NPWP ini sudah digunakan/);
        await visit('/admin/user-group/new');
        assert.equal(await page.locator('[name*="[profile]"]').count(), 0);
        await visit('/admin/user-role/new');
        assert.equal(await page.locator('[name*="[profile]"]').count(), 0);
        await visit('/admin/user-group/new');
        await fill('UserGroup[code]', 'OPS');
        await fill('UserGroup[name]', 'Operations');
        await submit('button.action-saveAndReturn');

        const rows = () => page.locator('table tbody tr.field-collection-item');
        const field = (row, key) => rows().nth(row).locator('[name$="[' + key + ']"]');
        const addMembership = async (entity, group, role, priority) => {
            const index = await rows().count();
            await page.locator('.field-collection-add-button').click();
            await field(index, 'entity').selectOption(entity);
            await field(index, 'group').selectOption(group);
            await field(index, 'role').selectOption(role);
            await field(index, 'priority').fill(priority);
            assert.ok(await field(index, 'active').isChecked());
        };
        const saveUser = () => submit('button.action-saveAndReturn');
        await visit('/admin/user/new');
        await assertTwoColumns('#User_firstName', '#User_lastName');
        await assertTwoColumns('#User_newPassword_first', '#User_newPassword_second');
        const membershipTable = page.getByRole('table', { name: 'Memberships' });
        const membershipHeaders = membershipTable.getByRole('columnheader');
        assert.equal(await membershipHeaders.count(), 7);
        assert.ok(await membershipHeaders.first().evaluate(header => parseFloat(getComputedStyle(header).paddingTop) >= 8));
        await addMembership('1', '1', '1', '5');
        if (loginTheme === '/css/admin.css') {
            const checkboxes = page.locator('#User_active, .field-collection-item input[type="checkbox"]');
            assert.ok(await checkboxes.evaluateAll(inputs => inputs.every(input => {
                const { width, height } = input.getBoundingClientRect();
                return width === height && height <= 20 && (!input.checked || getComputedStyle(input).backgroundImage !== 'none');
            })));
            assert.ok(await membershipTable.locator('select').evaluateAll(selects => selects.every(select =>
                getComputedStyle(select).backgroundImage !== 'none'
            )));
        }
        await checkTheme();
        await field(0, 'active').uncheck();
        await addMembership('1', '2', '2', '2');
        if (loginTheme === '/css/admin.css') {
            assert.equal(await membershipHeaders.first().evaluate(header => getComputedStyle(header).textTransform), 'uppercase');
            assert.notEqual(
                await rows().nth(0).locator('td').first().evaluate(cell => getComputedStyle(cell).backgroundColor),
                await rows().nth(1).locator('td').first().evaluate(cell => getComputedStyle(cell).backgroundColor)
            );
        }
        await addMembership('1', '1', '2', '10');
        await field(2, 'primary').check();
        await addMembership('2', '1', '2', '1');
        await field(3, 'primary').check();
        await fill('User[username]', 'reader');
        await fill('User[firstName]', 'Test');
        await fill('User[lastName]', 'Reader');
        await fill('User[email]', 'reader@example.org');
        await fill('User[newPassword][first]', password);
        await fill('User[newPassword][second]', password);
        await fill('User[profile][personal][note]', 'Hello');
        await page.setInputFiles('#User_profile_personal_photo_file', { name: 'photo.png', mimeType: 'image/png', buffer: Buffer.from(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', 'base64') });
        await submit('button.action-saveAndReturn');
        assert.match(await body(), /Test\s+Reader/);
        assert.match(await page.locator('#flash-messages').innerText(), /User created/);
        await logout();
        await login('reader@example.org', password);
        assert.match(await body(), /Application Dashboard/);
        assert.doesNotMatch(await body(), /Users|User Management/);
        assert.equal(await page.locator('a[href$="/admin/company-entity"], a[href$="/admin/settings"]').count(), 0);
        for (const locale of ['id', 'en']) {
            await visit('/admin/profile?_locale=' + locale);
            assert.match(await body(), locale === 'id' ? /Profil saya/ : /My profile/);
            assert.match(await body(), locale === 'id' ? /Catatan/ : /Note/);
            assert.equal(await page.locator('[name="form[profile][personal][note]"]').count(), 1);
            assert.equal(await page.locator('[name="form[profile][personal][secret]"]').count(), 0);
            assert.ok(await page.locator('[name="form[profile][personal][bio]"]').isDisabled());
            assert.equal(await page.locator('a[href$="/admin/user"], a[href$="/admin/company-entity"], a[href$="/admin/settings"]').count(), 0);
            await visit('/admin/company-entity', 403);
            await visit('/admin/user/1/edit', 403);
            await visit('/profiles/company_entity/1/fields/company.photo/photo', 403);
            await visit('/profiles/user/1/fields/personal.region/regions', 403);
            assert.equal((await page.request.post('/admin/company-entity/npwp-search')).status(), 403);
            await visit('/profiles/user/new/fields/personal.region/regions', 403);
        }
        await visit('/admin/profile');
        assert.equal(await page.inputValue('#form_profile_personal_note'), 'Hello');
        assert.equal(await page.locator('img[src*="/fields/personal.photo/photo"]').count(), 1);
        const ownerId = (await page.locator('img[src*="/fields/personal.photo/photo"]').getAttribute('src')).match(/\/profiles\/user\/(\d+)\//)[1];
        await visit('/profiles/user/' + ownerId + '/fields/personal.photo/photo');
        await visit('/profiles/user/' + ownerId + '/fields/personal.region/regions?country=ID');
        await visit('/admin/profile');
        const saveProfile = () => submit('.page-actions button[type=submit][form="profile-form"]');
        await fill('form[profile][personal][note]', 'Owner note');
        await fill('form[currentPassword]', 'incorrect');
        await saveProfile();
        await visit('/admin/profile');
        assert.equal(await page.inputValue('#form_profile_personal_note'), 'Hello');
        const token = await page.inputValue('[name="form[_token]"]');
        const hidden = await page.request.post('/admin/profile', { form: {
            'form[firstName]': 'Test',
            'form[lastName]': 'Reader',
            'form[email]': 'reader@example.org',
            'form[currentPassword]': password,
            'form[profile][personal][note]': 'Hello',
            'form[profile][personal][secret]': 'injected',
            'form[_token]': token,
        }});
        assert.equal(hidden.status(), 422);
        const readonly = await page.request.post('/admin/profile', { form: {
            'form[firstName]': 'Test',
            'form[lastName]': 'Reader',
            'form[email]': 'reader@example.org',
            'form[currentPassword]': password,
            'form[profile][personal][note]': 'Hello',
            'form[profile][personal][bio]': 'Hacked bio',
            'form[_token]': token,
        }});
        assert.equal(readonly.status(), 422);
        await visit('/admin/profile');
        assert.equal(await page.inputValue('#form_profile_personal_note'), 'Hello');
        await page.setInputFiles('#form_profile_personal_photo_file', { name: 'photo.png', mimeType: 'image/png', buffer: Buffer.from(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', 'base64') });
        await fill('form[currentPassword]', password);
        await saveProfile();
        assert.match(await body(), /Profile updated/);
        await page.check('#form_profile_personal_photo_remove');
        await fill('form[currentPassword]', password);
        await saveProfile();
        assert.equal(await page.locator('img[src*="/fields/personal.photo/photo"]').count(), 0);
        await visit('/profiles/user/' + ownerId + '/fields/personal.photo/photo', 404);
        await visit('/admin/settings', 403);
        assert.equal((await page.request.post('/admin/settings')).status(), 403);
        for (const [, path, , id] of masters) {
            await visit('/admin/' + path, 403);
            await visit('/admin/' + path + '/new', 403);
            await visit('/admin/' + path + '/' + id + '/edit', 403);
        }
        await visit('/admin/user', 403);
        await visit('/admin/user/1/edit', 403);
        await visit('/admin/profile');
        await fill('form[firstName]', 'Updated');
        await fill('form[currentPassword]', 'incorrect');
        await saveProfile();
        await visit('/admin/profile');
        assert.equal(await page.inputValue('#form_firstName'), 'Test');
        await fill('form[firstName]', 'Updated');
        await fill('form[currentPassword]', password);
        await saveProfile();
        assert.match(await body(), /Profile updated/);
        await fill('form[currentPassword]', password);
        await fill('form[newPassword][first]', next);
        await fill('form[newPassword][second]', password);
        await saveProfile();
        assert.match(await body(), /Passwords do not match/);
        await fill('form[currentPassword]', password);
        await fill('form[newPassword][first]', next);
        await fill('form[newPassword][second]', next);
        await saveProfile();
        assert.match(await body(), /Profile updated/);
        await logout();
        await login('reader', password);
        assert.match(await body(), /Invalid credentials/);
        await login('reader', next);
        assert.match(await body(), /Updated Reader/);
        await logout();
        await login('manager', password);
        await visit('/admin/user/2/edit');
        assert.equal(await page.inputValue('#User_profile_personal_note'), 'Hello');
        assert.equal(await rows().count(), 4);
        assert.equal(await field(0, 'entity').inputValue(), '1');
        assert.ok(await field(0, 'primary').isChecked());
        assert.equal(await field(3, 'entity').inputValue(), '2');
        assert.ok(await field(3, 'primary').isChecked());
        assert.equal(await field(3, 'priority').inputValue(), '1');
        assert.equal(await field(0, 'priority').inputValue(), '10');
        assert.equal(await field(1, 'group').inputValue(), '2');
        assert.equal(await field(2, 'role').inputValue(), '1');
        assert.ok(!await field(2, 'active').isChecked());
        await field(1, 'primary').check();
        await saveUser();
        assert.match(await body(), /Only one membership per entity may be primary/);
        await visit('/admin/user/2/edit');
        await addMembership('1', '1', '2', '3');
        await saveUser();
        assert.match(await body(), /This membership is already assigned/);
        await visit('/admin/user/2/edit');
        await field(1, 'group').selectOption('');
        await saveUser();
        assert.match(await body(), /Select both an entity and a group/);
        await visit('/admin/user/2/edit');
        await field(0, 'active').uncheck();
        await saveUser();
        assert.match(await body(), /A primary membership must be active/);
        await visit('/admin/user/2/edit');
        await field(2, 'active').check();
        await saveUser();
        const managerPage = page;
        const readerPage = await browser.newPage({ baseURL });
        page = readerPage;
        await visit('/login');
        await login('reader', next);
        await visit('/admin/user');
        assert.match(await body(), /User Management/);

        page = managerPage;
        await visit('/admin/user/2/edit?_locale=id');
        assert.match(await body(), /Keanggotaan/);
        assert.match(await body(), /Prioritas/i);
        assert.match(await body(), /utama per entitas/);
        assert.ok(await field(3, 'primary').isChecked());
        await field(2, 'active').uncheck();
        await saveUser();
        assert.match(await page.locator('#flash-messages').innerText(), /Pengguna berhasil diperbarui/);
        await visit('/admin/user?_locale=en');
        assert.match(await body(), /User Management/);

        page = readerPage;
        await visit('/admin/user');
        assert.equal(new URL(page.url()).pathname, '/login');
        await login('reader', next);
        await visit('/admin/user', 403);
        await readerPage.close();
        page = managerPage;
        await visit('/admin/user-role/2/edit');
        assert.equal(await page.inputValue('#UserRole_level'), '1000');
        await page.check('#UserRole_superadmin', { force: true });
        await submit('button.action-saveAndReturn');
        await logout();
        await login('reader', next);
        await visit('/admin/user');
        assert.match(await body(), /User Management/);
        await logout();
        await login('manager', password);
        await visit('/admin/user/2/edit');
        assert.equal(await rows().count(), 4);
        assert.ok(!await field(2, 'active').isChecked());
        assert.ok(await field(0, 'active').isChecked());
        for (let i = 0; i < 4; i++) {
            await page.locator('.field-collection-delete-button').last().click();
        }
        await page.locator('input[type=checkbox][name="User[active]"]').uncheck({ force: true });
        await submit('button.action-saveAndReturn');
        assert.equal(new URL(page.url()).pathname, '/admin/user');
        for (const [, path, name, id] of masters) {
            const url = '/admin/' + path;
            await visit(url);
            const token = await page.inputValue('#action-confirmation-form [name=token]');
            const response = await page.request.post(url + '/' + id + '/delete', { form: { token } });
            assert.equal(response.status(), 200);
            assert.match(await response.text(), /deleted/);
            await visit(url);
            assert.doesNotMatch(await body(), new RegExp(name + ' Updated'));
        }
        await logout();
        await login('reader', next);
        assert.match(await body(), /Invalid credentials/);
        console.log('Application settings, authentication, profile, translations, user management CRUD, memberships, superadmin permissions, profile forms, NPWP search and owner profile OK');
    } catch (error) {
        if (page) {
            console.error(new URL(page.url()).pathname);
            console.error(await page.locator('form input, form button').evaluateAll(nodes => nodes.map(n => n.name || n.className)));
        }
        throw error;
    } finally {
        await browser?.close();
        server?.kill();
        rmSync(temp, { recursive: true, force: true });
    }
}
test().catch(error => {
    console.error(error.name, error.syscall, error.code, error.stack?.split('\n').find(line => line.includes('auth.cjs:')));
    process.exitCode = 1;
});
