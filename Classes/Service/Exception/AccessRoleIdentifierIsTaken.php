<?php

declare(strict_types=1);

namespace Medienreaktor\NeosStudio\Service\Exception;

/**
 * Another access role has the identifier already. Identifiers are what roles
 * are addressed by on the command line and matched by on import, so they are
 * unique.
 */
final class AccessRoleIdentifierIsTaken extends \DomainException
{
    public static function because(string $reason): self
    {
        return new self($reason, 1765270002);
    }
}
