<?php

namespace App\Tests\ProfileBuilder;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ProfileBuilder\FieldDefinition;
use ProfileBuilder\Form\ImageType;
use ProfileBuilder\Form\ProfileForms;
use ProfileBuilder\Form\ProfileType;
use ProfileBuilder\Form\RegionType;
use ProfileBuilder\LocalizedText;
use Symfony\Component\Form\Extension\HttpFoundation\HttpFoundationExtension;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Translation\Loader\XliffFileLoader;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\Translator;
use Symfony\Component\Validator\Validation;

final class ProfileFormTest extends TestCase
{
    private ProfileForms $forms;
    private FormFactoryInterface $factory;
    private Translator $translator;
    /** @var array<string, FieldDefinition> */
    private array $fields = [];

    protected function setUp(): void
    {
        $catalog = new MemoryRegionCatalog();
        $translator = new Translator('en');
        $this->translator = $translator;
        $translator->addLoader('xlf', new XliffFileLoader());
        $translator->addLoader('yaml', new YamlFileLoader());
        $translator->addResource('xlf', dirname(__DIR__, 2).'/vendor/symfony/validator/Resources/translations/validators.id.xlf', 'id', 'validators');
        $translator->addResource('xlf', dirname(__DIR__, 2).'/vendor/symfony/form/Resources/translations/validators.id.xlf', 'id', 'validators');
        $translator->addResource('yaml', dirname(__DIR__, 2).'/translations/validators.id.yaml', 'id', 'validators');
        $translator->addResource('yaml', dirname(__DIR__, 2).'/translations/messages.id.yaml', 'id');
        $validator = Validation::createValidatorBuilder()->setTranslator($translator)->getValidator();
        $this->factory = Forms::createFormFactoryBuilder()
            ->addExtension(new HttpFoundationExtension())
            ->addExtension(new ValidatorExtension($validator))
            ->addType(new RegionType($catalog))
            ->addType(new ImageType())
            ->addType(new ProfileType())
            ->getFormFactory();
        $this->forms = new ProfileForms($this->factory);

        $label = new LocalizedText('Venue', 'Tempat');
        $help = new LocalizedText('Help', 'Bantuan');
        $options = [
            'open' => ['active' => true, 'label' => new LocalizedText('Open', 'Buka')],
            'closed' => ['active' => true, 'label' => new LocalizedText('Closed', 'Tutup')],
            'old' => ['active' => false, 'label' => new LocalizedText('Old', 'Lama')],
        ];
        foreach ([
            ['name', 'text', 'text', ['max_length' => 8], false],
            ['notes', 'text', 'textarea', ['max_length' => 20, 'rows' => 3], false],
            ['email', 'email', 'email', ['max_length' => 40], false],
            ['site', 'url', 'url', ['max_length' => 40], false],
            ['phone', 'tel', 'tel', ['max_length' => 8], false],
            ['count', 'integer', 'number', ['min' => -1, 'max' => 3], false],
            ['day', 'date', 'date', ['min' => '2024-01-01', 'max' => '2024-12-31'], false],
            ['flag', 'boolean', 'radio', [], true],
            ['status', 'choice', 'select', ['multiple' => false, 'options' => $options], false],
            ['mood', 'choice', 'radio', ['multiple' => false, 'options' => $options], false],
            ['tags', 'choice', 'multiselect', ['multiple' => true, 'max_choices' => 2, 'options' => $options], false],
            ['marks', 'choice', 'checkboxes', ['multiple' => true, 'max_choices' => 2, 'options' => $options], false],
            ['photo', 'image', 'file', [], false],
            ['region', 'region', 'region', [], false],
        ] as $index => [$code, $type, $widget, $settings, $required]) {
            $key = 'venue.'.$code;
            $this->fields[$key] = new FieldDefinition(
                $key, $code, $label, $help, $type, $widget,
                FieldDefinition::TYPES[$type]['formatters'][0],
                'edit', $required, $index, true, $settings,
            );
        }
    }

    /** @return iterable<array{string, string}> */
    public static function locales(): iterable
    {
        yield ['en', 'Venue', 'Yes', 'This value should not be null.'];
        yield ['id', 'Tempat', 'Ya', 'This value should not be null.'];
    }

    #[DataProvider('locales')]
    public function testWidgetsLabelsAndValidation(string $locale, string $label, string $yes, string $blank): void
    {
        $this->translator->setLocale($locale);
        $form = $this->create($locale);
        $view = $form->createView();
        self::assertSame($label, $view['venue']['name']->vars['label']);
        self::assertContains('textarea', self::prefixes($view['venue']['notes']->vars['block_prefixes']));
        self::assertSame('id' === $locale ? 'Negara' : 'Country', $view['venue']['region']['country_code']->vars['label']);
        $attr = $view['venue']['notes']->vars['attr'];
        self::assertIsArray($attr);
        self::assertSame(3, $attr['rows'] ?? null);
        self::assertContains('email', self::prefixes($view['venue']['email']->vars['block_prefixes']));
        self::assertContains('url', self::prefixes($view['venue']['site']->vars['block_prefixes']));
        self::assertContains('tel', self::prefixes($view['venue']['phone']->vars['block_prefixes']));
        self::assertContains('integer', self::prefixes($view['venue']['count']->vars['block_prefixes']));
        self::assertSame('single_text', $view['venue']['day']->vars['widget']);
        self::assertTrue($view['venue']['flag']->vars['expanded']);
        self::assertFalse($view['venue']['status']->vars['expanded']);
        self::assertTrue($view['venue']['mood']->vars['expanded']);
        self::assertTrue($view['venue']['tags']->vars['multiple']);
        self::assertTrue($view['venue']['marks']->vars['expanded']);
        self::assertFalse($form->get('venue')->get('photo')->getConfig()->getMapped());
        self::assertFalse($form->get('venue')->get('photo')->get('file')->getConfig()->getMapped());
        self::assertSame(RegionType::CREDIT, $view['venue']['region']->vars['region_credit']);
        self::assertSame(RegionType::REPOSITORY, $view['venue']['region']->vars['region_repository']);
        self::assertSame(RegionType::LICENSE, $view['venue']['region']->vars['region_license']);
        $choices = $view['venue']['flag']->vars['choices'];
        self::assertIsIterable($choices);
        $labels = [];
        foreach ($choices as $choice) {
            self::assertInstanceOf(\Symfony\Component\Form\ChoiceList\View\ChoiceView::class, $choice);
            $labels[] = $choice->label;
        }
        self::assertContains($yes, $labels);

        $form->submit($this->payload(['flag' => null, 'name' => '001']));
        self::assertFalse($form->isValid());
        self::assertSame($blank, (string) $form->get('venue')->get('flag')->getErrors()[0]->getMessage());
    }

    public function testSubmitKeepsCodesZerosAndFalse(): void
    {
        $form = $this->create('id', ['venue' => ['status' => 'open', 'region' => ['country_code' => 'ID', 'state_id' => 1, 'city_id' => 2]]]);
        $form->submit($this->payload([
            'name' => '001',
            'notes' => "a\nb",
            'email' => 'a@example.org',
            'site' => 'https://example.org',
            'phone' => '021',
            'count' => '0',
            'day' => '2024-02-29',
            'flag' => '0',
            'status' => 'closed',
            'mood' => 'open',
            'tags' => ['closed', 'open'],
            'marks' => ['open'],
            'region' => ['country_code' => 'ID', 'state_id' => '1', 'city_id' => '2'],
        ]));
        $errors = [];
        foreach ($form->getErrors(true) as $error) {
            $errors[] = $error->getOrigin()?->getName().': '.$error->getMessage();
        }
        self::assertTrue($form->isValid(), implode('; ', $errors));
        $patch = $this->forms->patch($form, $this->fields);
        self::assertSame('001', $patch['venue.name']);
        self::assertSame(0, $patch['venue.count']);
        self::assertFalse($patch['venue.flag']);
        self::assertSame('closed', $patch['venue.status']);
        self::assertSame(['closed', 'open'], $patch['venue.tags']);
        self::assertSame(['country_code' => 'ID', 'state_id' => 1, 'city_id' => 2], $patch['venue.region']);
        self::assertArrayNotHasKey('venue.photo', $patch);
    }

    public function testRejectsInvalidInput(): void
    {
        foreach ([
            ['name' => 'too-long-name'],
            ['email' => 'broken'],
            ['site' => 'ftp://example.org'],
            ['count' => '1.5'],
            ['count' => '9'],
            ['day' => '2024-02-30'],
            ['status' => 'missing'],
            ['status' => 'old'],
            ['tags' => ['open', 'closed', 'old']],
            ['region' => ['country_code' => 'ID', 'state_id' => '1', 'city_id' => '99']],
            ['region' => ['country_code' => 'SG', 'state_id' => '1', 'city_id' => '3']],
        ] as $change) {
            $form = $this->create('en');
            $form->submit($this->payload($change + ['flag' => '1']));
            self::assertFalse($form->isValid(), json_encode($change, JSON_THROW_ON_ERROR));
        }
    }

    public function testRegionHierarchyAndHistory(): void
    {
        $direct = $this->create('id');
        $direct->submit($this->payload(['flag' => '1', 'region' => ['country_code' => 'SG', 'state_id' => '', 'city_id' => '3']]));
        self::assertTrue($direct->isValid(), (string) $direct->getErrors(true));
        self::assertSame(['country_code' => 'SG', 'state_id' => null, 'city_id' => 3], $this->forms->patch($direct, $this->fields)['venue.region']);

        $changed = $this->create('en', ['venue' => ['region' => ['country_code' => 'ID', 'state_id' => 1, 'city_id' => 2]]]);
        $changed->submit($this->payload(['flag' => '1', 'region' => ['country_code' => 'SG', 'state_id' => '1', 'city_id' => '2']]));
        self::assertTrue($changed->isValid(), (string) $changed->getErrors(true));
        self::assertSame(['country_code' => 'SG', 'state_id' => null, 'city_id' => null], $this->forms->patch($changed, $this->fields)['venue.region']);

        $historical = ['country_code' => 'ID', 'state_id' => 9, 'city_id' => 8];
        $kept = $this->create('id', ['venue' => ['region' => $historical]]);
        $kept->submit($this->payload(['flag' => '1', 'region' => ['country_code' => 'ID', 'state_id' => '9', 'city_id' => '8']]));
        self::assertTrue($kept->isValid(), (string) $kept->getErrors(true));
        self::assertSame($historical, $this->forms->patch($kept, $this->fields)['venue.region']);

        $fresh = $this->create('en');
        $fresh->submit($this->payload(['flag' => '1', 'region' => ['country_code' => 'ID', 'state_id' => '9', 'city_id' => '8']]));
        self::assertFalse($fresh->isValid());
    }

    public function testImageUploadAndRemovalStaySeparate(): void
    {
        $form = $this->create('en');
        $form->submit($this->payload(['flag' => '1', 'photo' => ['remove' => '1']]));
        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
        self::assertNull($this->forms->patch($form, $this->fields)['venue.photo']);
    }

    /** @return list<string> */
    private static function prefixes(mixed $prefixes): array
    {
        self::assertIsArray($prefixes);
        $names = [];
        foreach ($prefixes as $prefix) {
            self::assertIsString($prefix);
            $names[] = $prefix;
        }

        return $names;
    }

    /**
     * @param array<string, array<string, mixed>> $values
     */
    private function create(string $locale, array $values = []): FormInterface
    {
        return $this->forms->create($this->fields, $values, $locale, array_keys($this->fields));
    }

    /**
     * @param array<string, mixed> $change
     * @return array<string, mixed>
     */
    private function payload(array $change): array
    {
        $venue = [
            'name' => 'Hall',
            'notes' => '',
            'email' => '',
            'site' => '',
            'phone' => '',
            'count' => '',
            'day' => '',
            'flag' => '1',
            'status' => '',
            'mood' => '',
            'tags' => [],
            'marks' => [],
            'photo' => ['remove' => false],
            'region' => ['country_code' => '', 'state_id' => '', 'city_id' => ''],
        ];

        return ['venue' => array_replace($venue, $change)];
    }
}
