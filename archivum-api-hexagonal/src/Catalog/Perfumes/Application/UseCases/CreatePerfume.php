<?php

declare(strict_types=1);

namespace Src\Catalog\Perfumes\Application\UseCases;

use Src\Catalog\Perfumes\Application\DTOs\CreatePerfumeCommand;
use Src\Catalog\Perfumes\Application\Services\PerfumeWordings;
use Src\Catalog\Perfumes\Domain\Contracts\PerfumeRepository;
use Src\Catalog\Perfumes\Domain\Entities\Perfume;
use Src\Catalog\Perfumes\Domain\ValueObjects\Brand;
use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeDetails;
use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeName;
use Src\Shared\Domain\Contracts\BusinessContext;
use Src\Shared\Domain\Contracts\TransactionRunner;

final readonly class CreatePerfume
{
    /** Receive the repository, the business of the session and the transaction ports. */
    public function __construct(
        private PerfumeRepository $perfumes,
        private BusinessContext $businessContext,
        private TransactionRunner $transaction,
    ) {}

    /** Register a perfume with its notes and tags in the business of the session. */
    public function execute(CreatePerfumeCommand $command): Perfume
    {
        return $this->transaction->run(function () use ($command): Perfume {
            $this->perfumes->lockWordings();
            $wordings = new PerfumeWordings($this->perfumes->wordingsInUse());

            $perfume = Perfume::create(
                $this->perfumes->nextId(),
                $this->businessContext->current(),
                new Brand($command->brand),
                new PerfumeName($command->name),
                new PerfumeDetails($command->concentration, $command->gender, $command->family, $command->description),
                $wordings->notes($command->notes),
                $wordings->tags($command->tags),
            );

            if (! $command->isActive) {
                $perfume->deactivate();
            }

            $this->perfumes->save($perfume);

            return $perfume;
        });
    }
}
