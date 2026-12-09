<?php

declare(strict_types=1);

namespace Medienreaktor\NeosStudio\Endpoint\AccessRoles;

use Medienreaktor\NeosStudio\Domain\Model;
use Medienreaktor\NeosStudio\Domain\Repository\AccessRoleRepository;
use Medienreaktor\NeosStudio\Endpoint\AccessRoles\RequestBody\AccessRoleCreate;
use Medienreaktor\NeosStudio\Endpoint\AccessRoles\RequestBody\AccessRoleMembersSet;
use Medienreaktor\NeosStudio\Endpoint\AccessRoles\RequestBody\AccessRoleUpdate;
use Medienreaktor\NeosStudio\Endpoint\AccessRoles\Response\AccessRoleCreated;
use Medienreaktor\NeosStudio\Endpoint\AccessRoles\Schema\AccessCapabilityList;
use Medienreaktor\NeosStudio\Endpoint\AccessRoles\Schema\AccessRole;
use Medienreaktor\NeosStudio\Endpoint\AccessRoles\Schema\AccessRoleId;
use Medienreaktor\NeosStudio\Endpoint\AccessRoles\Schema\AccessRoleList;
use Medienreaktor\NeosStudio\Endpoint\AccessRoles\Schema\AccessRoleListing;
use Medienreaktor\NeosStudio\Endpoint\AccessRoles\Schema\AccessRoleListingMeta;
use Medienreaktor\NeosStudio\Security\StudioScopes;
use Medienreaktor\NeosStudio\Service\AccessControlService;
use Medienreaktor\NeosStudio\Service\AccessRoleManager;
use Medienreaktor\NeosStudio\Service\Exception\AccessRoleIdentifierIsTaken;
use Medienreaktor\NeosStudio\Service\Exception\AccessRoleIsInvalid;
use Neos\Api\Security\ApiAuthContextProvider;
use Neos\Api\Shared\Response\Conflict;
use Neos\Api\Shared\Response\NotFound;
use Neos\Api\Shared\Response\UnprocessableContent;
use Neos\Neos\Domain\Model\UserId;
use Neos\OpenApi\Attributes\Operation;
use Neos\OpenApi\Attributes\RequestBody;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The access roles: named sets of constraints (sites, page tree, dimension
 * values, workspaces, capabilities) and the Neos users they apply to
 *
 * Administration, for administrators as the Neos users module is. A role only
 * ever narrows down what its members' Neos roles allow; users holding a bypass
 * role (administrators by default) can't be members, a role would have no
 * effect on them. What a user's roles leave open is getMyAccess.
 */
final readonly class AccessRoles
{
    public function __construct(
        private AccessRoleRepository $accessRoleRepository,
        private AccessControlService $accessControlService,
        private AccessRoleManager $accessRoleManager,
    ) {
    }

    #[Operation(
        path: '/accessroles',
        method: 'GET',
        summary: 'List the access roles',
        description: 'All access roles with their members, by label. meta has the capabilities a role can withhold, the Neos roles exempt from access roles and whether the content repository enforces them.',
        operationId: 'listAccessRoles',
        security: [
            ApiAuthContextProvider::SCOPES => [StudioScopes::ACCESSROLES_READ],
        ],
    )]
    public function list(): AccessRoleListing
    {
        $membersByRole = $this->accessRoleRepository->findAllMemberUserIds();
        $roles = array_map(
            static fn (Model\AccessRole $role) => AccessRole::from($role, $membersByRole[$role->id] ?? []),
            $this->accessRoleRepository->findAll(),
        );
        return new AccessRoleListing(
            new AccessRoleList(...$roles),
            new AccessRoleListingMeta(
                count($roles),
                AccessCapabilityList::all(),
                $this->accessControlService->bypassRoles(),
                $this->accessControlService->isEnforcedInContentRepository(),
            ),
        );
    }

    #[Operation(
        path: '/accessroles',
        method: 'POST',
        summary: 'Create an access role',
        description: 'An identifier that is taken is a 409, a member that doesn\'t exist or holds a bypass role a 422.',
        operationId: 'createAccessRole',
        security: [
            ApiAuthContextProvider::SCOPES => [StudioScopes::ACCESSROLES_UPDATE],
        ],
    )]
    public function create(
        #[RequestBody(description: 'The new access role')] AccessRoleCreate $newAccessRole,
        ServerRequestInterface $request,
    ): AccessRoleCreated|Conflict|UnprocessableContent {
        // AccessRoleCreate only validated the body, maps schematic can't build
        $values = self::body($request);
        $members = self::userIds($values['memberUserIds'] ?? []);
        if ($members instanceof UnprocessableContent) {
            return $members;
        }
        try {
            $role = $this->accessRoleManager->create(
                (string)$values['label'],
                isset($values['identifier']) ? (string)$values['identifier'] : null,
                (string)($values['description'] ?? ''),
                isset($values['constraints']) ? Model\AccessRoleConstraints::fromArray($values['constraints']) : null,
                (bool)($values['active'] ?? true),
                $members,
            );
        } catch (AccessRoleIdentifierIsTaken $e) {
            return Conflict::because($e->getMessage());
        } catch (AccessRoleIsInvalid $e) {
            return UnprocessableContent::because($e->problems[0] ?? $e->getMessage());
        }
        return new AccessRoleCreated(AccessRole::from($role, $this->accessRoleRepository->findMemberUserIds($role->id)));
    }

    #[Operation(
        path: '/accessroles/{accessRoleId}',
        method: 'GET',
        summary: 'Get an access role',
        description: 'The access role with its members.',
        operationId: 'getAccessRole',
        security: [
            ApiAuthContextProvider::SCOPES => [StudioScopes::ACCESSROLES_READ],
        ],
    )]
    public function get(AccessRoleId $accessRoleId): AccessRole|NotFound
    {
        $role = $this->resolve($accessRoleId);
        if (!$role instanceof Model\AccessRole) {
            return $role;
        }
        return AccessRole::from($role, $this->accessRoleRepository->findMemberUserIds($role->id));
    }

    #[Operation(
        path: '/accessroles/{accessRoleId}',
        method: 'PATCH',
        summary: 'Update an access role',
        description: 'Changes what is given, constraints and memberUserIds as a whole. A member that doesn\'t exist or holds a bypass role is a 422.',
        operationId: 'updateAccessRole',
        security: [
            ApiAuthContextProvider::SCOPES => [StudioScopes::ACCESSROLES_UPDATE],
        ],
    )]
    public function update(
        AccessRoleId $accessRoleId,
        #[RequestBody(description: 'The changes, what is left out stays as it is')] AccessRoleUpdate $changes,
        ServerRequestInterface $request,
    ): AccessRole|NotFound|UnprocessableContent {
        $role = $this->resolve($accessRoleId);
        if (!$role instanceof Model\AccessRole) {
            return $role;
        }
        // AccessRoleUpdate only validated the body, maps schematic can't build
        $values = self::body($request);
        $members = isset($values['memberUserIds']) ? self::userIds($values['memberUserIds']) : null;
        if ($members instanceof UnprocessableContent) {
            return $members;
        }
        try {
            $updated = $this->accessRoleManager->update(
                $role,
                isset($values['label']) ? (string)$values['label'] : null,
                isset($values['description']) ? (string)$values['description'] : null,
                isset($values['constraints']) ? Model\AccessRoleConstraints::fromArray($values['constraints']) : null,
                isset($values['active']) ? (bool)$values['active'] : null,
                $members,
            );
        } catch (AccessRoleIsInvalid $e) {
            return UnprocessableContent::because($e->problems[0] ?? $e->getMessage());
        }
        return AccessRole::from($updated, $this->accessRoleRepository->findMemberUserIds($updated->id));
    }

    #[Operation(
        path: '/accessroles/{accessRoleId}/members',
        method: 'PUT',
        summary: 'Set the members of an access role',
        description: 'Replaces the members. A user that doesn\'t exist or holds a bypass role is a 422.',
        operationId: 'setAccessRoleMembers',
        security: [
            ApiAuthContextProvider::SCOPES => [StudioScopes::ACCESSROLES_UPDATE],
        ],
    )]
    public function setMembers(
        AccessRoleId $accessRoleId,
        #[RequestBody(description: 'The members')] AccessRoleMembersSet $members,
    ): AccessRole|NotFound|UnprocessableContent {
        $role = $this->resolve($accessRoleId);
        if (!$role instanceof Model\AccessRole) {
            return $role;
        }
        $userIds = self::userIds($members->userIds);
        if ($userIds instanceof UnprocessableContent) {
            return $userIds;
        }
        try {
            $this->accessRoleManager->setMembers($role, $userIds);
        } catch (AccessRoleIsInvalid $e) {
            return UnprocessableContent::because($e->problems[0] ?? $e->getMessage());
        }
        return AccessRole::from($role, $this->accessRoleRepository->findMemberUserIds($role->id));
    }

    #[Operation(
        path: '/accessroles/{accessRoleId}',
        method: 'DELETE',
        summary: 'Delete an access role',
        description: 'Its members simply aren\'t restricted by it any more.',
        operationId: 'deleteAccessRole',
        security: [
            ApiAuthContextProvider::SCOPES => [StudioScopes::ACCESSROLES_UPDATE],
        ],
    )]
    public function delete(AccessRoleId $accessRoleId): NotFound|null
    {
        $role = $this->resolve($accessRoleId);
        if (!$role instanceof Model\AccessRole) {
            return $role;
        }
        $this->accessRoleManager->delete($role);
        return null;
    }

    private function resolve(AccessRoleId $accessRoleId): Model\AccessRole|NotFound
    {
        return $this->accessRoleRepository->findById($accessRoleId->value)
            ?? NotFound::because(sprintf('There is no access role with the ID %s', $accessRoleId->value));
    }

    /**
     * The members as user IDs; whether they exist and may be members at all
     * is the AccessRoleManager's to decide
     *
     * @param mixed $userIds the user IDs, validated by the body's schema
     * @return list<UserId>|UnprocessableContent
     */
    private static function userIds(mixed $userIds): array|UnprocessableContent
    {
        $members = [];
        foreach (is_array($userIds) ? $userIds : [] as $userId) {
            try {
                $members[] = UserId::fromString((string)$userId);
            } catch (\InvalidArgumentException) {
                return UnprocessableContent::because(sprintf('There is no user with the ID %s', $userId));
            }
        }
        return $members;
    }

    /**
     * @return array<string, mixed>
     */
    private static function body(ServerRequestInterface $request): array
    {
        $body = $request->getBody();
        if ($body->isSeekable()) {
            $body->rewind();
        }
        $values = json_decode($body->getContents(), true, flags: JSON_THROW_ON_ERROR);
        return is_array($values) ? $values : [];
    }
}
