<?php

declare(strict_types=1);

namespace Medienreaktor\NeosStudio\Service;

use Medienreaktor\NeosStudio\Domain\Model\AccessRole;
use Medienreaktor\NeosStudio\Domain\Model\AccessRoleConstraints;
use Neos\Flow\Annotations as Flow;
use Neos\Neos\Domain\Model\UserId;

/**
 * One access role an import creates, changes or deletes
 *
 * An update carries only what differs from the stored role; everything else
 * is null and stays as it is. An update without any difference is empty, and
 * applying it writes nothing.
 */
#[Flow\Proxy(false)]
final readonly class AccessRoleChange
{
    public const CREATE = 'create';
    public const UPDATE = 'update';
    public const DELETE = 'delete';

    /**
     * @param list<UserId>|null $members
     * @param list<string> $differences what an update changes, for the reader
     */
    private function __construct(
        public string $kind,
        public string $identifier,
        public ?AccessRole $role,
        public ?string $label,
        public ?string $description,
        public ?AccessRoleConstraints $constraints,
        public ?bool $active,
        public ?array $members,
        public array $differences,
    ) {
    }

    /** @param list<UserId> $members */
    public static function create(
        string $identifier,
        string $label,
        string $description,
        AccessRoleConstraints $constraints,
        bool $active,
        array $members,
    ): self {
        return new self(self::CREATE, $identifier, null, $label, $description, $constraints, $active, $members, []);
    }

    /**
     * @param list<UserId> $members
     * @param array<int, string> $currentMemberIds
     */
    public static function update(
        AccessRole $role,
        string $label,
        string $description,
        AccessRoleConstraints $constraints,
        bool $active,
        array $members,
        array $currentMemberIds,
    ): self {
        $differences = [];
        if ($label !== $role->label) {
            $differences[] = 'label';
        }
        if ($description !== $role->description) {
            $differences[] = 'description';
        }
        if ($active !== $role->active) {
            $differences[] = $active ? 'activated' : 'deactivated';
        }
        $constraintsDiffer = $constraints->toJsonString() !== $role->constraints->toJsonString();
        if ($constraintsDiffer) {
            foreach (AccessRoleExchange::constraintsToArray($constraints) as $key => $value) {
                if ($value != AccessRoleExchange::constraintsToArray($role->constraints)[$key]) {
                    $differences[] = $key;
                }
            }
        }
        $memberIds = array_map(static fn (UserId $userId) => $userId->value, $members);
        $added = array_values(array_diff($memberIds, $currentMemberIds));
        $removed = array_values(array_diff($currentMemberIds, $memberIds));
        if ($added !== [] || $removed !== []) {
            $differences[] = sprintf('members (+%d, -%d)', count($added), count($removed));
        }

        return new self(
            self::UPDATE,
            $role->identifier,
            $role,
            $label !== $role->label ? $label : null,
            $description !== $role->description ? $description : null,
            $constraintsDiffer ? $constraints : null,
            $active !== $role->active ? $active : null,
            $added !== [] || $removed !== [] ? $members : null,
            $differences,
        );
    }

    public static function delete(AccessRole $role): self
    {
        return new self(self::DELETE, $role->identifier, $role, null, null, null, null, null, []);
    }

    public function isEmpty(): bool
    {
        return $this->kind === self::UPDATE && $this->differences === [];
    }
}
