<?php
declare(strict_types=1);

namespace Cvms\Integration;

/**
 * Authorized Court Case Number Record (CNR) integration contract (M-24).
 * Implementations must query official/authorized court endpoints or return
 * SERVICE_UNAVAILABLE cleanly without inventing fake court case data.
 */
interface CaseLookupInterface
{
    public function lookupByCnr(string $cnrNumber): CaseLookupResult;
}
