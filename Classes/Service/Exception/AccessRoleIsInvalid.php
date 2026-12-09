<?php

declare(strict_types=1);

namespace Medienreaktor\NeosStudio\Service\Exception;

/**
 * An access role was refused as given: an empty label, a member who doesn't
 * exist or holds a bypass role, a site or workspace that isn't there. Carries
 * every problem found, not just the first, so a caller can report them all.
 */
final class AccessRoleIsInvalid extends \DomainException
{
    /** @var list<string> */
    public readonly array $problems;

    /** @param list<string> $problems */
    private function __construct(array $problems)
    {
        $this->problems = $problems;
        parent::__construct(implode("\n", $problems), 1765270001);
    }

    public static function because(string ...$problems): self
    {
        return new self(array_values($problems));
    }
}
