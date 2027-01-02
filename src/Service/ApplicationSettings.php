<?php

namespace App\Service;

use App\Entity\Option;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Contracts\Service\ResetInterface;

final class ApplicationSettings implements ResetInterface
{
    public const LANGUAGES = ['en' => 'English', 'id' => 'Bahasa Indonesia'];
    public const DATES = ['dd/MM/yyyy' => 'd/m/Y', 'MM/dd/yyyy' => 'm/d/Y', 'yyyy-MM-dd' => 'Y-m-d', 'dd-MM-yyyy' => 'd-m-Y'];
    public const SIDEBAR_WIDTH_PATTERN = '/\A(?:[23][0-9]{2}|400)\z/';
    public const NUMBERS = [
        '1,234.56' => ['.', ','],
        '1.234,56' => [',', '.'],
        '1 234,56' => [',', ' '],
    ];
    public const FLASH_TOAST_POSITIONS = [
        'bottom-right' => 'Bottom right',
        'top-right' => 'Top right',
    ];
    private const DEFAULTS = [
        'application_name' => 'SIM',
        'logo' => '',
        'favicon' => '',
        'login_image' => '',
        'copyright' => '',
        'sidebar_width' => '',
        'timezone' => 'Asia/Jakarta',
        'number_format' => '1,234.56',
        'default_language' => 'en',
        'date_format' => 'dd/MM/yyyy',
        'flash_toast_autohide_seconds' => '6',
        'flash_toast_position' => 'bottom-right',
    ];
    private const IMAGE_MIME_TYPES = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
    ];

    /** @var array<string, Option>|null */
    private ?array $options = null;

    public function __construct(
        private readonly EntityManagerInterface $em,
        #[Autowire('%kernel.project_dir%/public/uploads/logos')]
        private readonly string $logoDirectory,
        private readonly Filesystem $files,
    ) {
    }

    public function reset(): void
    {
        $this->options = null;
    }

    /** @return array<string, string> */
    public function values(): array
    {
        if (null === $this->options) {
            $rows = $this->em->getRepository(Option::class)->findBy(['name' => array_keys(self::DEFAULTS)]);
            $this->options = array_column($rows, null, 'name');
        }

        return array_column($this->options, 'value', 'name') + self::DEFAULTS;
    }

    /** @param array<string, string> $values */
    public function save(
        array $values,
        ?UploadedFile $logoUpload,
        bool $removeLogo,
        ?UploadedFile $faviconUpload = null,
        bool $removeFavicon = false,
        ?UploadedFile $loginImageUpload = null,
        bool $removeLoginImage = false,
    ): void {
        $current = $this->values();
        $values['logo'] = $this->storeUploadedFile($current['logo'], $logoUpload, $removeLogo, self::IMAGE_MIME_TYPES);
        $values['favicon'] = $this->storeUploadedFile($current['favicon'], $faviconUpload, $removeFavicon, [
            ...self::IMAGE_MIME_TYPES,
            'image/svg+xml' => 'svg',
            'image/x-icon' => 'ico',
            'image/vnd.microsoft.icon' => 'ico',
        ]);
        $values['login_image'] = $this->storeUploadedFile($current['login_image'], $loginImageUpload, $removeLoginImage, self::IMAGE_MIME_TYPES);

        try {
            foreach (array_intersect_key($values, self::DEFAULTS) as $name => $value) {
                $option = $this->options[$name] ??= new Option($name, $value);
                $option->value = $value;
                $this->em->persist($option);
            }
            $this->em->flush();
        } catch (\Throwable $error) {
            foreach (['logo' => $logoUpload, 'favicon' => $faviconUpload, 'login_image' => $loginImageUpload] as $field => $upload) {
                if ($upload && $values[$field] !== $current[$field]) {
                    $this->files->remove($this->logoDirectory.'/'.$values[$field]);
                }
            }
            throw $error;
        }

        foreach (['logo' => $current['logo'], 'favicon' => $current['favicon'], 'login_image' => $current['login_image']] as $field => $oldFile) {
            if ($oldFile !== $values[$field]) {
                $this->removeStoredFile($oldFile);
            }
        }
    }

    public function faviconAssetPath(): ?string
    {
        $favicon = $this->values()['favicon'];

        return $favicon !== '' ? 'uploads/logos/'.$favicon : null;
    }

    /** @param array<string, string> $mimeToExtension */
    private function storeUploadedFile(string $current, ?UploadedFile $upload, bool $remove, array $mimeToExtension): string
    {
        if ($remove) {
            return '';
        }
        if (!$upload) {
            return $current;
        }
        $mimeType = $upload->getMimeType() ?? '';
        if (!isset($mimeToExtension[$mimeType])) {
            throw new \InvalidArgumentException(sprintf('Unsupported file type "%s".', $mimeType));
        }
        $filename = bin2hex(random_bytes(16)).'.'.$mimeToExtension[$mimeType];
        $this->files->mkdir($this->logoDirectory, 0755);
        $upload->move($this->logoDirectory, $filename);

        return $filename;
    }

    private function removeStoredFile(string $filename): void
    {
        if (preg_match('/^[a-f0-9]{32}\.(png|jpg|webp|svg|ico)$/D', $filename)) {
            $this->files->remove($this->logoDirectory.'/'.$filename);
        }
    }
}
