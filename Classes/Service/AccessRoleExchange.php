<?php

declare(strict_types=1);

namespace Medienreaktor\NeosStudio\Service;

use Doctrine\DBAL\Connection;
use Medienreaktor\NeosStudio\Domain\Model\AccessRole;
use Medienreaktor\NeosStudio\Domain\Model\AccessRoleConstraints;
use Medienreaktor\NeosStudio\Domain\Repository\AccessRoleRepository;
use Medienreaktor\NeosStudio\Service\Exception\AccessRoleIsInvalid;
use Neos\ContentRepository\Core\SharedModel\ContentRepository\ContentRepositoryId;
use Neos\Flow\Annotations as Flow;
use Neos\Neos\Domain\Model\UserId;

/**
 * Access roles as a document: exported from one installation, reviewed, and
 * imported into another
 *
 * The document addresses everything by name - roles by identifier, members by
 * backend username, sites, workspaces and dimension values by theirs - so it
 * means the same thing wherever the project is installed. Page-tree rules
 * keep their node aggregate IDs, which content keeps across installations,
 * and carry the page's title and path for the reader.
 *
 * An import is all or nothing. Every role in the document is checked first,
 * and only a document without a single problem is written, in one
 * transaction.
 */
#[Flow\Scope('singleton')]
final readonly class AccessRoleExchange
{
    public const FORMAT_VERSION = 1;

    public function __construct(
        private AccessRoleRepository $accessRoleRepository,
        private AccessRoleManager $accessRoleManager,
        private AccessRoleReferences $references,
        private Connection $dbal,
    ) {
    }

    /**
     * @return array{formatVersion: int, accessRoles: array<string, array<string, mixed>>}
     */
    public function export(): array
    {
        $membersByRole = $this->accessRoleRepository->findAllMemberUserIds();
        $roles = [];
        foreach ($this->accessRoleRepository->findAll() as $role) {
            $members = array_map($this->references->usernameOf(...), $membersByRole[$role->id] ?? []);
            sort($members);
            $roles[$role->identifier] = [
                'label' => $role->label,
                'description' => $role->description,
                'active' => $role->active,
                'constraints' => self::constraintsToArray($role->constraints),
                'members' => $members,
            ];
        }
        ksort($roles);

        return [
            'formatVersion' => self::FORMAT_VERSION,
            'accessRoles' => $roles,
        ];
    }

    /**
     * What importing $document would change, or the problems that prevent it.
     * Changes nothing.
     *
     * @param array<mixed> $document
     */
    public function plan(array $document, ContentRepositoryId $contentRepositoryId, bool $prune = false): AccessRoleImportPlan
    {
        $problems = [];
        if (($document['formatVersion'] ?? null) !== self::FORMAT_VERSION) {
            return new AccessRoleImportPlan([], [sprintf('The document has to have "formatVersion: %d"', self::FORMAT_VERSION)]);
        }
        $entries = $document['accessRoles'] ?? null;
        if (!is_array($entries)) {
            return new AccessRoleImportPlan([], ['The document has no "accessRoles"']);
        }

        $changes = [];
        foreach ($entries as $identifier => $entry) {
            $identifier = (string)$identifier;
            $entryProblems = [];
            if (AccessRole::identifierFromLabel($identifier) !== $identifier) {
                $entryProblems[] = sprintf('"%s" is not a valid identifier, it would be "%s"', $identifier, AccessRole::identifierFromLabel($identifier));
            }
            if (!is_array($entry)) {
                $problems[] = sprintf('%s: has to be a mapping', $identifier);
                continue;
            }
            $label = trim((string)($entry['label'] ?? ''));
            if ($label === '') {
                $entryProblems[] = 'The label must not be empty';
            }
            $constraints = AccessRoleConstraints::fromArray(is_array($entry['constraints'] ?? null) ? $entry['constraints'] : []);
            $existing = $this->accessRoleRepository->findByIdentifier($identifier);
            array_push($entryProblems, ...$this->references->problemsWithNewNames($constraints, $existing?->constraints, $contentRepositoryId));

            $memberIds = [];
            foreach (is_array($entry['members'] ?? null) ? $entry['members'] : [] as $username) {
                $username = (string)$username;
                if (str_contains($username, '*') || str_contains($username, '?')) {
                    $entryProblems[] = sprintf('Members are listed by username, not by pattern: "%s"', $username);
                    continue;
                }
                $found = $this->references->userIdsByUsername($username);
                if ($found === []) {
                    $entryProblems[] = sprintf('There is no backend user "%s"', $username);
                    continue;
                }
                $memberIds[] = $found[0];
            }
            try {
                $memberIds = array_map(UserId::fromString(...), $this->accessRoleManager->validMembers($memberIds));
            } catch (AccessRoleIsInvalid $e) {
                array_push($entryProblems, ...$e->problems);
            }

            if ($entryProblems !== []) {
                foreach ($entryProblems as $problem) {
                    $problems[] = sprintf('%s: %s', $identifier, $problem);
                }
                continue;
            }

            $description = trim((string)($entry['description'] ?? ''));
            $active = (bool)($entry['active'] ?? true);
            $changes[] = $existing === null
                ? AccessRoleChange::create($identifier, $label, $description, $constraints, $active, $memberIds)
                : AccessRoleChange::update(
                    $existing,
                    $label,
                    $description,
                    $constraints,
                    $active,
                    $memberIds,
                    $this->accessRoleRepository->findMemberUserIds($existing->id),
                );
        }

        if ($prune) {
            foreach ($this->accessRoleRepository->findAll() as $role) {
                if (!array_key_exists($role->identifier, $entries)) {
                    $changes[] = AccessRoleChange::delete($role);
                }
            }
        }

        return new AccessRoleImportPlan($changes, $problems);
    }

    /**
     * Writes a plan without problems, in one transaction
     */
    public function apply(AccessRoleImportPlan $plan): void
    {
        if (!$plan->isApplicable()) {
            throw AccessRoleIsInvalid::because(...$plan->problems);
        }
        $this->dbal->transactional(function () use ($plan): void {
            foreach ($plan->changes as $change) {
                match ($change->kind) {
                    AccessRoleChange::CREATE => $this->accessRoleManager->create(
                        (string)$change->label,
                        $change->identifier,
                        (string)$change->description,
                        $change->constraints,
                        $change->active ?? true,
                        $change->members ?? [],
                    ),
                    AccessRoleChange::UPDATE => $change->isEmpty() ? null : $this->accessRoleManager->update(
                        $change->role ?? throw new \LogicException('An update needs its role', 1765270010),
                        $change->label,
                        $change->description,
                        $change->constraints,
                        $change->active,
                        $change->members,
                    ),
                    AccessRoleChange::DELETE => $this->accessRoleManager->delete(
                        $change->role ?? throw new \LogicException('A deletion needs its role', 1765270011),
                    ),
                    default => throw new \LogicException(sprintf('Unknown change "%s"', $change->kind), 1765270012),
                };
            }
        });
    }

    /**
     * The constraints as the document holds them: the stored shape, with
     * maps as plain arrays so YAML writes them readably
     *
     * @return array<string, mixed>
     */
    public static function constraintsToArray(AccessRoleConstraints $constraints): array
    {
        $array = $constraints->jsonSerialize();
        $array['dimensionValues'] = $constraints->dimensionValues;
        $array['capabilities'] = $constraints->capabilities;

        return $array;
    }
}
