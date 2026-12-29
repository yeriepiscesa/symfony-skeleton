<?php

namespace App\Command;

use App\Region\LocalRegionCatalog;
use App\Region\RegionCatalogUpdate;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:regions:restore', description: 'Restore the previous local SIM region catalog snapshot')]
final class RestoreRegionsCommand
{
    public function __construct(private readonly ?RegionCatalogUpdate $updates = null)
    {
    }

    public function __invoke(SymfonyStyle $io, LocalRegionCatalog $catalog): int
    {
        $io->writeln("Data by Countries States Cities Database https://github.com/dr5hn/countries-states-cities-database\nODbL 1.0 https://opendatacommons.org/licenses/odbl/1-0/");
        ($this->updates ?? new RegionCatalogUpdate())->restore($catalog->path);
        $io->success('Previous catalog snapshot restored.');

        return Command::SUCCESS;
    }
}
