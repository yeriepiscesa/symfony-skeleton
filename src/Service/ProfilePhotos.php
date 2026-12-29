<?php

namespace App\Service;

use App\Entity\CompanyEntity;
use App\Entity\ProfileField;
use App\Entity\ProfileTarget;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PostPersistEventArgs;
use Doctrine\ORM\Event\PostRemoveEventArgs;
use Doctrine\ORM\Event\PostUpdateEventArgs;
use Doctrine\ORM\Event\PreRemoveEventArgs;
use Doctrine\ORM\Events;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Validator\Constraints\Image;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** @phpstan-type Photo array{id: string, contents: string} */
#[AsDoctrineListener(Events::postPersist)]
#[AsDoctrineListener(Events::postUpdate)]
#[AsDoctrineListener(Events::preRemove)]
#[AsDoctrineListener(Events::postRemove)]
final readonly class ProfilePhotos
{
    /** @var \WeakMap<object, array<string, Photo|null>> */
    private \WeakMap $pending;

    /** @var \WeakMap<object, list<string>> */
    private \WeakMap $removed;

    public function __construct(
        private ValidatorInterface $validator,
        #[Autowire('%kernel.project_dir%/var/profile-photos')]
        private string $directory,
    ) {
        $this->pending = new \WeakMap();
        $this->removed = new \WeakMap();
    }

    public static function constraint(): Image
    {
        return new Image(
            extensions: ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'],
            maxSize: 1_000_000, maxWidth: 2048, maxHeight: 2048,
            detectCorrupted: function_exists('imagecreatefromstring'),
        );
    }

    public function respond(#[\SensitiveParameter] string $id): ?BinaryFileResponse
    {
        $path = $this->path($id);
        if (null === $path || !is_file($path)) {
            return null;
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return null;
        }
        $response = new BinaryFileResponse($path);
        $response->headers->set('Content-Type', $mime);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, 'photo');

        return $response;
    }

    /** @return Photo|null */
    public function prepare(#[\SensitiveParameter] mixed $upload): ?array
    {
        if (null === $upload) {
            return null;
        }
        if (!$upload instanceof UploadedFile || count($this->validator->validate($upload, self::constraint()))) {
            throw new \InvalidArgumentException('Invalid profile photo.');
        }

        return ['id' => bin2hex(random_bytes(24)), 'contents' => $upload->getContent()];
    }

    /** @param Photo|null $image */
    public function schedule(User|CompanyEntity $record, string $key, #[\SensitiveParameter] ?array $image): void
    {
        $this->pending[$record] ??= [];
        $this->pending[$record][$key] = $image;
    }

    public function postPersist(PostPersistEventArgs $event): void
    {
        $this->store($event);
    }

    public function postUpdate(PostUpdateEventArgs $event): void
    {
        $this->store($event);
    }

    private function store(PostPersistEventArgs|PostUpdateEventArgs $event): void
    {
        $record = $event->getObject();
        if (!isset($this->pending[$record])) {
            return;
        }
        $em = $event->getObjectManager();
        $connection = $em->getConnection();
        if (!$connection instanceof ProfileConnection) {
            throw new \LogicException('Missing profile transaction support.');
        }
        $change = $em->getUnitOfWork()->getEntityChangeSet($record)['profileData'] ?? [null, null];
        /** @var array{?array<string, array<string, mixed>>, ?array<string, array<string, mixed>>} $change */
        [$before, $after] = $change;
        foreach ($this->pending[$record] as $key => $photo) {
            [$set, $field] = explode('.', $key);
            if (($after[$set][$field] ?? null) !== ($photo['id'] ?? null)) {
                continue;
            }
            $old = $this->path($before[$set][$field] ?? null);
            $new = null === $photo ? null : $this->write($photo);
            $connection->trackPhoto($old, $new);
        }
        unset($this->pending[$record]);
    }

    public function preRemove(PreRemoveEventArgs $event): void
    {
        $record = $event->getObject();
        if (!$record instanceof User && !$record instanceof CompanyEntity) {
            return;
        }
        // An unflushed replacement may already have changed the in-memory ID.
        $em = $event->getObjectManager();
        $data = $em->getUnitOfWork()->getOriginalEntityData($record)['profileData'] ?? null;
        if (!is_array($data) || !$data) {
            return;
        }
        $paths = [];
        foreach ($em->getRepository(ProfileField::class)->findBy(['type' => 'image']) as $field) {
            $set = $data[$field->profileSet->code] ?? null;
            if (is_array($set) && $field->profileSet->target === ProfileTarget::forRecord($record)) {
                $path = $this->path($set[$field->code] ?? null);
                if (null !== $path) {
                    $paths[] = $path;
                }
            }
        }
        $this->removed[$record] = $paths;
    }

    public function postRemove(PostRemoveEventArgs $event): void
    {
        $record = $event->getObject();
        foreach ($this->removed[$record] ?? [] as $path) {
            $connection = $event->getObjectManager()->getConnection();
            if (!$connection instanceof ProfileConnection) {
                throw new \LogicException('Missing profile transaction support.');
            }
            $connection->trackPhoto($path, null);
        }
        unset($this->removed[$record], $this->pending[$record]);
    }

    private function path(mixed $id): ?string
    {
        return is_string($id) && preg_match('/^[a-f0-9]{48}$/D', $id) ? $this->directory.'/'.$id : null;
    }

    /** @param Photo $photo */
    private function write(#[\SensitiveParameter] array $photo): string
    {
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new \RuntimeException('Private photo storage unavailable.');
        }
        $path = $this->directory.'/'.$photo['id'];
        $file = @fopen($path, 'xb');
        if (!$file) {
            throw new \RuntimeException('Cannot create private photo.');
        }
        $written = @chmod($path, 0600) && @fwrite($file, $photo['contents']) === strlen($photo['contents']);
        if (!@fclose($file) || !$written) {
            @unlink($path);
            throw new \RuntimeException('Cannot store private photo.');
        }

        return $path;
    }
}
