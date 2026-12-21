<?php

namespace Hgabka\HttpCacheBundle\Command;

use Hgabka\HttpCacheBundle\Purger\CachePurgerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'hgabka:http-cache:clear', description: 'Empties the HTTP cache of the pages')]
final readonly class ClearCommand
{
    public function __construct(private CachePurgerInterface $purger)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $this->purger->purgeAll();
        $io->success('The HTTP cache is empty.');

        return Command::SUCCESS;
    }
}
