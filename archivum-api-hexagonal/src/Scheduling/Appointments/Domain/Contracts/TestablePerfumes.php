<?php

declare(strict_types=1);

namespace Src\Scheduling\Appointments\Domain\Contracts;

/** Port that answers which perfumes the store can give to smell: those with ml available in an open bottle (R12). */
interface TestablePerfumes
{
    /**
     * @param  list<string>  $perfumeIds
     * @return list<string> the perfumes of the list that can be tried in the store of the context
     */
    public function among(array $perfumeIds): array;
}
