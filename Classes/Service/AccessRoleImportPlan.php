<?php

declare(strict_types=1);

namespace Medienreaktor\NeosStudio\Service;

use Neos\Flow\Annotations as Flow;

/**
 * What an access role import would do - or, if it has problems, why it won't
 * do anything at all
 */
#[Flow\Proxy(false)]
final readonly class AccessRoleImportPlan
{
    /**
     * @param list<AccessRoleChange> $changes
     * @param list<string> $problems
     */
    public function __construct(
        public array $changes,
        public array $problems,
    ) {
    }

    public function isApplicable(): bool
    {
        return $this->problems === [];
    }

    public function changesAnything(): bool
    {
        foreach ($this->changes as $change) {
            if (!$change->isEmpty()) {
                return true;
            }
        }

        return false;
    }
}
