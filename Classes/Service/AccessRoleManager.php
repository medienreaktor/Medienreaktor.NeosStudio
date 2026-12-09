<?php

declare(strict_types=1);

namespace Medienreaktor\NeosStudio\Service;

use Medienreaktor\NeosStudio\Domain\Model\AccessRole;
use Medienreaktor\NeosStudio\Domain\Model\AccessRoleConstraints;
use Medienreaktor\NeosStudio\Domain\Repository\AccessRoleRepository;
use Medienreaktor\NeosStudio\Service\Exception\AccessRoleIdentifierIsTaken;
use Medienreaktor\NeosStudio\Service\Exception\AccessRoleIsInvalid;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\Utility\Algorithms;
use Neos\Neos\Domain\Model\UserId;
use Neos\Neos\Domain\Service\UserService;

/**
 * The one way access roles are created, changed and removed
 *
 * The API endpoint and the CLI both write through here, so a role the one
 * accepts is a role the other accepts: a label that isn't empty, an identifier
 * nobody else has, and members that exist and hold no bypass role (a role
 * would have no effect on those).
 *
 * Nothing here checks who is asking - that is the endpoint's scopes and the
 * CLI's shell access.
 */
#[Flow\Scope('singleton')]
final readonly class AccessRoleManager
{
    public function __construct(
        private AccessRoleRepository $accessRoleRepository,
        private AccessControlService $accessControlService,
        private UserService $userService,
    ) {
    }

    /**
     * @param list<UserId> $members
     * @throws AccessRoleIdentifierIsTaken|AccessRoleIsInvalid
     */
    public function create(
        string $label,
        ?string $identifier = null,
        string $description = '',
        ?AccessRoleConstraints $constraints = null,
        bool $active = true,
        array $members = [],
    ): AccessRole {
        $label = trim($label);
        if ($label === '') {
            throw AccessRoleIsInvalid::because('The label must not be empty');
        }
        $identifier = AccessRole::identifierFromLabel(
            $identifier !== null && trim($identifier) !== '' ? $identifier : $label,
        );
        if ($this->accessRoleRepository->findByIdentifier($identifier) !== null) {
            throw AccessRoleIdentifierIsTaken::because(sprintf('There is an access role with the identifier %s already', $identifier));
        }
        $memberIds = $this->validMembers($members);

        $now = new \DateTimeImmutable();
        $role = new AccessRole(
            Algorithms::generateUUID(),
            $identifier,
            $label,
            trim($description),
            $constraints ?? AccessRoleConstraints::unrestricted(),
            $active,
            $now,
            $now,
        );
        $this->accessRoleRepository->add($role);
        $this->accessRoleRepository->setMembers($role->id, $memberIds);

        return $role;
    }

    /**
     * Changes what is given; null leaves a value as it is. Members, when
     * given, replace the current ones.
     *
     * @param list<UserId>|null $members
     * @throws AccessRoleIsInvalid
     */
    public function update(
        AccessRole $role,
        ?string $label = null,
        ?string $description = null,
        ?AccessRoleConstraints $constraints = null,
        ?bool $active = null,
        ?array $members = null,
    ): AccessRole {
        if ($label !== null && trim($label) === '') {
            throw AccessRoleIsInvalid::because('The label must not be empty');
        }
        $memberIds = $members !== null ? $this->validMembers($members) : null;

        $updated = new AccessRole(
            $role->id,
            $role->identifier,
            $label !== null ? trim($label) : $role->label,
            $description !== null ? trim($description) : $role->description,
            $constraints ?? $role->constraints,
            $active ?? $role->active,
            $role->createdAt,
            new \DateTimeImmutable(),
        );
        $this->accessRoleRepository->update($updated);
        if ($memberIds !== null) {
            $this->accessRoleRepository->setMembers($updated->id, $memberIds);
        }

        return $updated;
    }

    /**
     * @param list<UserId> $members
     * @throws AccessRoleIsInvalid
     */
    public function setMembers(AccessRole $role, array $members): void
    {
        $this->accessRoleRepository->setMembers($role->id, $this->validMembers($members));
    }

    public function delete(AccessRole $role): void
    {
        $this->accessRoleRepository->remove($role->id);
    }

    /**
     * Existing users without a bypass role, as strings for the repository,
     * without duplicates
     *
     * @param list<UserId> $members
     * @return list<string>
     * @throws AccessRoleIsInvalid
     */
    public function validMembers(array $members): array
    {
        $bypassRoles = $this->accessControlService->bypassRoles();
        $problems = [];
        $memberIds = [];
        foreach ($members as $userId) {
            $user = $this->userService->findUserById($userId);
            if ($user === null) {
                $problems[] = sprintf('There is no user with the ID %s', $userId->value);
                continue;
            }
            foreach ($this->userService->getAllRoles($user) as $flowRole) {
                if (in_array($flowRole->getIdentifier(), $bypassRoles, true)) {
                    $problems[] = sprintf('%s has the role %s, which access roles don\'t apply to', $user->getLabel(), $flowRole->getIdentifier());
                    continue 2;
                }
            }
            $memberIds[] = $userId->value;
        }
        if ($problems !== []) {
            throw AccessRoleIsInvalid::because(...$problems);
        }

        return array_values(array_unique($memberIds));
    }
}
