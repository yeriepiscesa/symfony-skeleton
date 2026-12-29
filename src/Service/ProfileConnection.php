<?php

namespace App\Service;

use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

// Doctrine postFlush may still be inside the caller's outer transaction.
#[Exclude]
final class ProfileConnection extends Connection
{
    /** @var array<int, list<array{?string, ?string}>> */
    private array $photos = [];

    public function trackPhoto(?string $old, ?string $new): void
    {
        $this->photos[$this->getTransactionNestingLevel()][] = [$old, $new];
    }

    public function commit(): void
    {
        $level = $this->getTransactionNestingLevel();
        try {
            parent::commit();
        } catch (\Throwable $error) {
            $this->finish($level, false);
            throw $error;
        }
        $this->finish($level, true);
    }

    public function rollBack(): void
    {
        $level = $this->getTransactionNestingLevel();
        parent::rollBack();
        $this->finish($level, false);
    }

    public function close(): void
    {
        parent::close();
        foreach (array_keys($this->photos) as $level) {
            $this->finish($level, false);
        }
    }

    private function finish(int $level, bool $committed): void
    {
        $changes = $this->photos[$level] ?? [];
        unset($this->photos[$level]);
        foreach ($changes as [$old, $new]) {
            if ($committed && $level > 1) {
                $this->photos[$level - 1][] = [$old, $new];
                continue;
            }
            $path = $committed ? $old : $new;
            if (null !== $path && is_file($path) && !@unlink($path)) {
                error_log('Private profile photo cleanup failed.');
            }
        }
    }
}
