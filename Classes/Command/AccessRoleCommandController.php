<?php

declare(strict_types=1);

namespace Medienreaktor\NeosStudio\Command;

use Medienreaktor\NeosStudio\Domain\Model\AccessRole;
use Medienreaktor\NeosStudio\Domain\Model\AccessRoleConstraints;
use Medienreaktor\NeosStudio\Domain\Model\NodeTreeRule;
use Medienreaktor\NeosStudio\Domain\Repository\AccessRoleRepository;
use Medienreaktor\NeosStudio\Service\AccessControlService;
use Medienreaktor\NeosStudio\Service\AccessRoleChange;
use Medienreaktor\NeosStudio\Service\AccessRoleExchange;
use Medienreaktor\NeosStudio\Service\AccessRoleManager;
use Medienreaktor\NeosStudio\Service\AccessRoleReferences;
use Medienreaktor\NeosStudio\Service\Exception\AccessRoleIdentifierIsTaken;
use Medienreaktor\NeosStudio\Service\Exception\AccessRoleIsInvalid;
use Neos\ContentRepository\Core\SharedModel\ContentRepository\ContentRepositoryId;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\Cli\CommandController;
use Neos\Flow\Cli\Exception\StopCommandException;
use Neos\Neos\Domain\Model\UserId;
use Symfony\Component\Yaml\Yaml;

/**
 * Manage the Studio's access roles
 *
 * Access roles narrow down what editors may do: which sites, pages, dimension
 * values and workspaces they reach, and whether they may edit, create, delete
 * and move. Roles are addressed by their identifier, users by their backend
 * username. accessrole:export and accessrole:import move a whole setup from
 * one installation to another.
 */
#[Flow\Scope('singleton')]
class AccessRoleCommandController extends CommandController
{
    public function __construct(
        private readonly AccessRoleRepository $accessRoleRepository,
        private readonly AccessRoleManager $accessRoleManager,
        private readonly AccessRoleReferences $references,
        private readonly AccessRoleExchange $exchange,
        private readonly AccessControlService $accessControlService,
    ) {
        parent::__construct();
    }

    /**
     * List the access roles
     *
     * Every role with what it narrows down and how many members it has. "all"
     * means the role doesn't restrict that axis.
     */
    public function listCommand(): void
    {
        $membersByRole = $this->accessRoleRepository->findAllMemberUserIds();
        $rows = [];
        foreach ($this->accessRoleRepository->findAll() as $role) {
            $constraints = $role->constraints;
            $rows[] = [
                $role->identifier,
                $role->label,
                $role->active ? 'yes' : 'no',
                self::listOrAll($constraints->siteNodeNames),
                $constraints->nodeTreeRules === [] ? 'all' : (string)count($constraints->nodeTreeRules),
                self::dimensionsOrAll($constraints->dimensionValues),
                self::listOrAll($constraints->workspaceNames),
                $constraints->allowPublishToLive ? 'yes' : 'no',
                self::withheld($constraints) ?: '-',
                (string)count($membersByRole[$role->id] ?? []),
            ];
        }
        if ($rows === []) {
            $this->outputLine('There are no access roles.');
            return;
        }
        $this->output->outputTable($rows, ['Identifier', 'Label', 'Active', 'Sites', 'Pages', 'Dimensions', 'Workspaces', 'Live', 'Withheld', 'Members']);
        $this->outputLine();
        $this->outputLine('Exempt from access roles: %s', [implode(', ', $this->accessControlService->bypassRoles()) ?: '-']);
    }

    /**
     * Show an access role
     *
     * Its constraints, page-tree rules and members.
     *
     * @param string $role Identifier of the access role
     */
    public function showCommand(string $role): void
    {
        $accessRole = $this->requireRole($role);
        $constraints = $accessRole->constraints;

        $this->outputLine('<b>%s</b> (%s)%s', [$accessRole->label, $accessRole->identifier, $accessRole->active ? '' : ' - inactive']);
        if ($accessRole->description !== '') {
            $this->outputLine($accessRole->description);
        }
        $this->outputLine();
        $this->output->outputTable([
            ['Sites', self::listOrAll($constraints->siteNodeNames)],
            ['Dimensions', self::dimensionsOrAll($constraints->dimensionValues)],
            ['Workspaces', self::listOrAll($constraints->workspaceNames)],
            ['Personal workspace', $constraints->allowPersonalWorkspace ? 'yes' : 'no'],
            ['Publish to live', $constraints->allowPublishToLive ? 'yes' : 'no'],
            ['Withheld', self::withheld($constraints) ?: '-'],
        ]);

        $this->outputLine();
        if ($constraints->nodeTreeRules === []) {
            $this->outputLine('Pages: the whole page tree');
        } else {
            $this->output->outputTable(array_map(
                static fn (NodeTreeRule $rule) => [
                    strtolower($rule->mode),
                    $rule->path !== '' ? $rule->path : $rule->label,
                    $rule->includeDescendants ? 'with sub-pages' : 'this page only',
                    $rule->nodeAggregateId,
                ],
                $constraints->nodeTreeRules,
            ), ['Rule', 'Page', 'Scope', 'Node']);
        }

        $this->outputLine();
        $members = $this->accessRoleRepository->findMemberUserIds($accessRole->id);
        if ($members === []) {
            $this->outputLine('Members: none');
            return;
        }
        $rows = array_map(fn (string $userId) => [$this->references->usernameOf($userId), $this->references->userLabelOf($userId)], $members);
        usort($rows, static fn (array $a, array $b) => strcmp($a[0], $b[0]));
        $this->output->outputTable($rows, ['Username', 'Name']);
    }

    /**
     * Create an access role
     *
     * A new role restricts nothing unless told to. Lists are comma separated;
     * dimensions are given as "dimension:value,value" with several dimensions
     * separated by ";" (Flow reads "=" as an option assignment).
     *
     * Example:
     *   ./flow accessrole:create "UK editors" --sites protego-uk --members "jane,john"
     *
     * @param string $label Name of the role, shown to administrators and editors
     * @param string|null $identifier Identifier to address the role by; derived from the label if left out
     * @param string $description What the role is for
     * @param string|null $sites Site node names the role is limited to
     * @param string|null $workspaces Shared and root workspaces the role may work in
     * @param string|null $dimensions Dimension values the role is limited to, e.g. "language:en,de"
     * @param string|null $withhold Capabilities the role withholds: editNodes, createNodes, deleteNodes, moveNodes
     * @param bool $noPersonalWorkspace Take away the own personal workspace
     * @param bool $noPublishToLive Disallow publishing into live
     * @param bool $inactive Create the role switched off
     * @param string|null $members Backend usernames of the members
     * @param string $contentRepository Content repository the workspaces and dimensions belong to
     */
    public function createCommand(
        string $label,
        ?string $identifier = null,
        string $description = '',
        ?string $sites = null,
        ?string $workspaces = null,
        ?string $dimensions = null,
        ?string $withhold = null,
        bool $noPersonalWorkspace = false,
        bool $noPublishToLive = false,
        bool $inactive = false,
        ?string $members = null,
        string $contentRepository = 'default',
    ): void {
        $constraints = AccessRoleConstraints::create(
            siteNodeNames: self::list($sites),
            dimensionValues: $this->dimensionValues($dimensions),
            workspaceNames: self::list($workspaces),
            allowPersonalWorkspace: !$noPersonalWorkspace,
            allowPublishToLive: !$noPublishToLive,
            capabilities: $this->capabilities($withhold),
        );
        $this->rejectNewNames($constraints, null, $contentRepository);
        $memberIds = [];
        foreach (self::list($members) as $username) {
            array_push($memberIds, ...$this->requireUsers($username));
        }

        try {
            $role = $this->accessRoleManager->create($label, $identifier, $description, $constraints, !$inactive, $memberIds);
        } catch (AccessRoleIdentifierIsTaken | AccessRoleIsInvalid $e) {
            $this->fail($e);
        }
        $this->outputLine('Created the access role <b>%s</b> (%s).', [$role->label, $role->identifier]);
    }

    /**
     * Rename an access role
     *
     * Its identifier stays as it is.
     *
     * @param string $role Identifier of the access role
     * @param string $label The new name
     */
    public function setLabelCommand(string $role, string $label): void
    {
        $this->updateRole($this->requireRole($role), label: $label);
        $this->outputLine('Renamed the access role %s to "%s".', [$role, trim($label)]);
    }

    /**
     * Describe what an access role is for
     *
     * Administrators see the description next to the role in the Studio.
     *
     * @param string $role Identifier of the access role
     * @param string $description The description, "" to remove it
     */
    public function setDescriptionCommand(string $role, string $description): void
    {
        $this->updateRole($this->requireRole($role), description: $description);
        $this->outputLine('Changed the description of the access role %s.', [$role]);
    }

    /**
     * Limit an access role to sites
     *
     * Replaces the role's sites. Its members reach only the sites named.
     *
     * @param string $role Identifier of the access role
     * @param string $sites Comma separated site node names, "" for every site
     * @param string $contentRepository Content repository to check against
     */
    public function setSitesCommand(string $role, string $sites, string $contentRepository = 'default'): void
    {
        $accessRole = $this->requireRole($role);
        $this->updateConstraints($accessRole, $contentRepository, siteNodeNames: self::list($sites));
        $this->outputLine('The access role %s now covers %s.', [$role, self::listOrAll(self::list($sites), 'every site')]);
    }

    /**
     * Limit an access role to workspaces
     *
     * Names shared and root workspaces - live among them. The own personal
     * workspace is a switch of its own, see accessrole:setcapabilities.
     *
     * @param string $role Identifier of the access role
     * @param string $workspaces Comma separated workspace names, "" for every workspace
     * @param string $contentRepository Content repository the workspaces belong to
     */
    public function setWorkspacesCommand(string $role, string $workspaces, string $contentRepository = 'default'): void
    {
        $accessRole = $this->requireRole($role);
        $this->updateConstraints($accessRole, $contentRepository, workspaceNames: self::list($workspaces));
        $this->outputLine('The access role %s now works in %s.', [$role, self::listOrAll(self::list($workspaces), 'every workspace')]);
    }

    /**
     * Limit an access role to values of a dimension
     *
     * Replaces the role's values for that dimension; other dimensions stay as they are.
     *
     * @param string $role Identifier of the access role
     * @param string $dimension The dimension, e.g. "language"
     * @param string $values Comma separated values, "" for every value
     * @param string $contentRepository Content repository the dimension belongs to
     */
    public function setDimensionCommand(string $role, string $dimension, string $values, string $contentRepository = 'default'): void
    {
        $accessRole = $this->requireRole($role);
        $dimensionValues = $accessRole->constraints->dimensionValues;
        $dimensionValues[$dimension] = self::list($values);
        $this->updateConstraints($accessRole, $contentRepository, dimensionValues: $dimensionValues);
        $this->outputLine('The access role %s now covers %s of the dimension %s.', [$role, self::listOrAll(self::list($values), 'every value'), $dimension]);
    }

    /**
     * Set what an access role allows doing
     *
     * Only what is given changes.
     *
     * @param string $role Identifier of the access role
     * @param string|null $withhold Capabilities to withhold, replacing the current ones: editNodes, createNodes, deleteNodes, moveNodes; "" withholds none
     * @param string|null $personalWorkspace "yes" or "no": whether members keep their own personal workspace
     * @param string|null $publishToLive "yes" or "no": whether members may publish into live
     */
    public function setCapabilitiesCommand(string $role, ?string $withhold = null, ?string $personalWorkspace = null, ?string $publishToLive = null): void
    {
        $accessRole = $this->requireRole($role);
        $this->updateConstraints(
            $accessRole,
            'default',
            capabilities: $withhold !== null ? $this->capabilities($withhold) : null,
            allowPersonalWorkspace: $personalWorkspace !== null ? $this->yesNo($personalWorkspace, 'personal-workspace') : null,
            allowPublishToLive: $publishToLive !== null ? $this->yesNo($publishToLive, 'publish-to-live') : null,
        );
        $this->outputLine('Changed what the access role %s allows.', [$role]);
    }

    /**
     * Allow a page to an access role
     *
     * Once a role allows any page, the pages it doesn't allow are closed to
     * it. The rule nearest to a page decides, so a denied page inside an
     * allowed branch stays denied.
     *
     * @param string $role Identifier of the access role
     * @param string $page Node aggregate ID of the page
     * @param bool $onlyThisPage Leave the page's sub-pages out
     * @param string $contentRepository Content repository the page belongs to
     */
    public function allowCommand(string $role, string $page, bool $onlyThisPage = false, string $contentRepository = 'default'): void
    {
        $this->setRule($role, $page, NodeTreeRule::MODE_ALLOW, !$onlyThisPage, $contentRepository);
    }

    /**
     * Deny a page to an access role
     *
     * A role with only deny rules leaves the rest of the page tree open.
     *
     * @param string $role Identifier of the access role
     * @param string $page Node aggregate ID of the page
     * @param bool $onlyThisPage Leave the page's sub-pages out
     * @param string $contentRepository Content repository the page belongs to
     */
    public function denyCommand(string $role, string $page, bool $onlyThisPage = false, string $contentRepository = 'default'): void
    {
        $this->setRule($role, $page, NodeTreeRule::MODE_DENY, !$onlyThisPage, $contentRepository);
    }

    /**
     * Remove the rule for a page from an access role
     *
     * The page then follows the rules of its nearest ancestor that has one.
     *
     * @param string $role Identifier of the access role
     * @param string $page Node aggregate ID of the page
     */
    public function removeRuleCommand(string $role, string $page): void
    {
        $accessRole = $this->requireRole($role);
        $rules = array_values(array_filter(
            $accessRole->constraints->nodeTreeRules,
            static fn (NodeTreeRule $rule) => $rule->nodeAggregateId !== $page,
        ));
        if (count($rules) === count($accessRole->constraints->nodeTreeRules)) {
            $this->failWith(sprintf('The access role %s has no rule for the page %s.', $role, $page));
        }
        $this->updateConstraints($accessRole, 'default', nodeTreeRules: $rules);
        $this->outputLine('Removed the rule for the page %s from the access role %s.', [$page, $role]);
    }

    /**
     * Add members to an access role
     *
     * Users holding a role that access roles don't apply to (see accessrole:list) can't be members.
     *
     * @param string $role Identifier of the access role
     * @param string $username Backend username; * and ? match several, as in user:addrole
     */
    public function addMemberCommand(string $role, string $username): void
    {
        $accessRole = $this->requireRole($role);
        $current = $this->accessRoleRepository->findMemberUserIds($accessRole->id);
        $added = array_values(array_filter(
            $this->requireUsers($username),
            static fn (UserId $userId) => !in_array($userId->value, $current, true),
        ));
        if ($added === []) {
            $this->outputLine('Nothing to add: everyone matching "%s" is a member of %s already.', [$username, $role]);
            return;
        }
        $this->setMembers($accessRole, [...array_map(UserId::fromString(...), $current), ...$added]);
        foreach ($added as $userId) {
            $this->outputLine('Added %s to the access role %s.', [$this->references->usernameOf($userId->value), $role]);
        }
    }

    /**
     * Remove members from an access role
     *
     * A user left without any access role may do everything, or nothing with
     * accessControl.restrictUnassignedUsers.
     *
     * @param string $role Identifier of the access role
     * @param string $username Backend username; * and ? match several, as in user:removerole
     */
    public function removeMemberCommand(string $role, string $username): void
    {
        $accessRole = $this->requireRole($role);
        $removing = array_map(static fn (UserId $userId) => $userId->value, $this->requireUsers($username));
        $current = $this->accessRoleRepository->findMemberUserIds($accessRole->id);
        $remaining = array_values(array_diff($current, $removing));
        if (count($remaining) === count($current)) {
            $this->outputLine('Nothing to remove: nobody matching "%s" is a member of %s.', [$username, $role]);
            return;
        }
        $this->setMembers($accessRole, array_map(UserId::fromString(...), $remaining));
        foreach (array_intersect($current, $removing) as $userId) {
            $this->outputLine('Removed %s from the access role %s.', [$this->references->usernameOf($userId), $role]);
        }
    }

    /**
     * Switch an access role on
     *
     * Its members are restricted by it again.
     *
     * @param string $role Identifier of the access role
     */
    public function activateCommand(string $role): void
    {
        $this->updateRole($this->requireRole($role), active: true);
        $this->outputLine('Activated the access role %s.', [$role]);
    }

    /**
     * Switch an access role off
     *
     * Its members aren't restricted by it while it is off.
     *
     * @param string $role Identifier of the access role
     */
    public function deactivateCommand(string $role): void
    {
        $this->updateRole($this->requireRole($role), active: false);
        $this->outputLine('Deactivated the access role %s.', [$role]);
    }

    /**
     * Delete an access role
     *
     * Its members aren't restricted by it any more.
     *
     * @param string $role Identifier of the access role
     */
    public function deleteCommand(string $role): void
    {
        $this->accessRoleManager->delete($this->requireRole($role));
        $this->outputLine('Deleted the access role %s.', [$role]);
    }

    /**
     * Export the access roles
     *
     * Writes every role with its constraints and members (by backend
     * username) as YAML, for accessrole:import on another installation. The
     * file names users - keep it where personal data may be kept.
     *
     * @param string|null $file File to write; the output if left out
     */
    public function exportCommand(?string $file = null): void
    {
        $export = $this->exchange->export();
        $yaml = "# Neos Studio access roles, exported " . (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM) . "\n"
            . "# Import with: ./flow accessrole:import <file> --dry-run\n"
            . Yaml::dump($export, 6, 2, Yaml::DUMP_EMPTY_ARRAY_AS_SEQUENCE);
        if ($file === null) {
            $this->output($yaml);
            return;
        }
        if (file_put_contents($file, $yaml) === false) {
            $this->failWith(sprintf('Could not write %s', $file));
        }
        $this->outputLine('Exported %d access roles to %s.', [count($export['accessRoles']), $file]);
    }

    /**
     * Import access roles
     *
     * Creates the roles of the file that don't exist and brings the existing
     * ones in line with it, matched by identifier. Every role is checked
     * first: members have to exist as backend users, sites, workspaces,
     * dimension values and pages have to exist here. If anything is wrong,
     * nothing is imported.
     *
     * @param string $file File written by accessrole:export
     * @param bool $dryRun Only show what would change
     * @param bool $prune Also delete roles the file doesn't have
     * @param string $contentRepository Content repository the workspaces, dimensions and pages belong to
     */
    public function importCommand(string $file, bool $dryRun = false, bool $prune = false, string $contentRepository = 'default'): void
    {
        if (!is_file($file) || !is_readable($file)) {
            $this->failWith(sprintf('Cannot read %s', $file));
        }
        try {
            $document = Yaml::parseFile($file);
        } catch (\Throwable $e) {
            $this->failWith(sprintf('%s is not valid YAML: %s', $file, $e->getMessage()));
        }
        $plan = $this->exchange->plan(is_array($document) ? $document : [], ContentRepositoryId::fromString($contentRepository), $prune);

        if (!$plan->isApplicable()) {
            $this->outputLine('<error>Nothing was imported, the file has problems:</error>');
            foreach ($plan->problems as $problem) {
                $this->outputLine('  - %s', [$problem]);
            }
            $this->quit(1);
        }

        $rows = [];
        foreach ($plan->changes as $change) {
            $rows[] = [
                $change->identifier,
                $change->isEmpty() ? 'unchanged' : $change->kind,
                match ($change->kind) {
                    AccessRoleChange::CREATE => sprintf(count($change->members ?? []) === 1 ? '%d member' : '%d members', count($change->members ?? [])),
                    AccessRoleChange::UPDATE => implode(', ', $change->differences),
                    default => '',
                },
            ];
        }
        if ($rows !== []) {
            $this->output->outputTable($rows, ['Access role', 'Change', 'Details']);
        }
        if (!$plan->changesAnything()) {
            $this->outputLine('The access roles match the file already.');
            return;
        }
        if ($dryRun) {
            $this->outputLine('Dry run, nothing was changed.');
            return;
        }
        try {
            $this->exchange->apply($plan);
        } catch (\Throwable $e) {
            $this->failWith(sprintf('Nothing was imported, writing failed and was rolled back: %s', $e->getMessage()));
        }
        $this->outputLine('Imported the access roles.');
    }

    private function requireRole(string $identifier): AccessRole
    {
        $role = $this->accessRoleRepository->findByIdentifier($identifier) ?? $this->accessRoleRepository->findById($identifier);
        if ($role === null) {
            $this->failWith(sprintf('There is no access role "%s", see ./flow accessrole:list', $identifier));
        }

        return $role;
    }

    /** @return list<UserId> */
    private function requireUsers(string $usernameOrPattern): array
    {
        $userIds = $this->references->userIdsByUsername($usernameOrPattern);
        if ($userIds === []) {
            $this->failWith(sprintf('There is no backend user matching "%s"', $usernameOrPattern));
        }

        return $userIds;
    }

    /** @param list<UserId> $members */
    private function setMembers(AccessRole $role, array $members): void
    {
        try {
            $this->accessRoleManager->setMembers($role, $members);
        } catch (AccessRoleIsInvalid $e) {
            $this->fail($e);
        }
    }

    private function updateRole(AccessRole $role, ?string $label = null, ?string $description = null, ?AccessRoleConstraints $constraints = null, ?bool $active = null): void
    {
        try {
            $this->accessRoleManager->update($role, $label, $description, $constraints, $active);
        } catch (AccessRoleIsInvalid $e) {
            $this->fail($e);
        }
    }

    /**
     * Replaces the given parts of a role's constraints, after checking any
     * name new to the role exists
     *
     * @param array<int, string>|null $siteNodeNames
     * @param array<int, NodeTreeRule>|null $nodeTreeRules
     * @param array<string, array<int, string>>|null $dimensionValues
     * @param array<int, string>|null $workspaceNames
     * @param array<string, bool>|null $capabilities
     */
    private function updateConstraints(
        AccessRole $role,
        string $contentRepository,
        ?array $siteNodeNames = null,
        ?array $nodeTreeRules = null,
        ?array $dimensionValues = null,
        ?array $workspaceNames = null,
        ?bool $allowPersonalWorkspace = null,
        ?bool $allowPublishToLive = null,
        ?array $capabilities = null,
    ): void {
        $current = $role->constraints;
        $constraints = AccessRoleConstraints::create(
            $siteNodeNames ?? $current->siteNodeNames,
            $nodeTreeRules ?? $current->nodeTreeRules,
            $dimensionValues ?? $current->dimensionValues,
            $workspaceNames ?? $current->workspaceNames,
            $allowPersonalWorkspace ?? $current->allowPersonalWorkspace,
            $allowPublishToLive ?? $current->allowPublishToLive,
            $capabilities ?? $current->capabilities,
        );
        $this->rejectNewNames($constraints, $current, $contentRepository);
        $this->updateRole($role, constraints: $constraints);
    }

    private function setRule(string $role, string $page, string $mode, bool $includeDescendants, string $contentRepository): void
    {
        $accessRole = $this->requireRole($role);
        $rule = $this->references->ruleFor(ContentRepositoryId::fromString($contentRepository), $page, $mode, $includeDescendants);
        if ($rule === null) {
            $this->failWith(sprintf('There is no page "%s" in the live workspace', $page));
        }
        $rules = array_values(array_filter(
            $accessRole->constraints->nodeTreeRules,
            static fn (NodeTreeRule $existing) => $existing->nodeAggregateId !== $rule->nodeAggregateId,
        ));
        $rules[] = $rule;
        $this->updateConstraints($accessRole, $contentRepository, nodeTreeRules: $rules);
        $this->outputLine(
            'The access role %s now %s %s%s.',
            [$role, $mode === NodeTreeRule::MODE_ALLOW ? 'allows' : 'denies', $rule->path, $includeDescendants ? ' with its sub-pages' : ''],
        );
    }

    private function rejectNewNames(AccessRoleConstraints $constraints, ?AccessRoleConstraints $previous, string $contentRepository): void
    {
        $problems = $this->references->problemsWithNewNames($constraints, $previous, ContentRepositoryId::fromString($contentRepository));
        if ($problems !== []) {
            $this->fail(AccessRoleIsInvalid::because(...$problems));
        }
    }

    /** @throws StopCommandException */
    private function fail(\Throwable $e): never
    {
        $this->failWith(...($e instanceof AccessRoleIsInvalid ? $e->problems : [$e->getMessage()]));
    }

    /** @return array<string, list<string>> */
    private function dimensionValues(?string $dimensions): array
    {
        $values = [];
        foreach (array_filter(array_map('trim', explode(';', (string)$dimensions))) as $dimension) {
            if (!str_contains($dimension, ':')) {
                $this->failWith(sprintf('Dimensions are given as "dimension:value,value", got "%s"', $dimension));
            }
            [$dimensionId, $list] = explode(':', $dimension, 2);
            $values[trim($dimensionId)] = self::list($list);
        }

        return $values;
    }

    /** @return array<string, bool> */
    private function capabilities(?string $withhold): array
    {
        $capabilities = [];
        foreach (self::list($withhold) as $capability) {
            if (!in_array($capability, AccessRoleConstraints::CAPABILITIES, true)) {
                $this->failWith(sprintf('Unknown capability "%s", known are %s', $capability, implode(', ', AccessRoleConstraints::CAPABILITIES)));
            }
            $capabilities[$capability] = false;
        }

        return $capabilities;
    }

    private function yesNo(string $value, string $option): bool
    {
        return match (strtolower(trim($value))) {
            'yes', 'true', '1' => true,
            'no', 'false', '0' => false,
            default => $this->failWith(sprintf('--%s takes "yes" or "no", got "%s"', $option, $value)),
        };
    }

    /**
     * Reports the problems and ends the command with exit code 1
     *
     * @throws StopCommandException
     */
    private function failWith(string ...$problems): never
    {
        foreach ($problems as $problem) {
            $this->outputLine('<error>%s</error>', [$problem]);
        }
        $this->quit(1);
    }

    /** @return list<string> */
    private static function list(?string $csv): array
    {
        return array_values(array_unique(array_filter(array_map('trim', explode(',', (string)$csv)), static fn (string $item) => $item !== '')));
    }

    /** @param array<int, string> $items */
    private static function listOrAll(array $items, string $all = 'all'): string
    {
        return $items === [] ? $all : implode(', ', $items);
    }

    /** @param array<string, array<int, string>> $dimensionValues */
    private static function dimensionsOrAll(array $dimensionValues): string
    {
        if ($dimensionValues === []) {
            return 'all';
        }

        return implode('; ', array_map(
            static fn (string $dimension, array $values) => $dimension . ':' . implode(',', $values),
            array_keys($dimensionValues),
            $dimensionValues,
        ));
    }

    private static function withheld(AccessRoleConstraints $constraints): string
    {
        return implode(', ', array_keys(array_filter($constraints->capabilities, static fn (bool $granted) => !$granted)));
    }
}
