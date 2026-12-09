<?php

declare(strict_types=1);

namespace Medienreaktor\NeosStudio\Service;

use Medienreaktor\NeosStudio\Domain\Model\AccessRoleConstraints;
use Medienreaktor\NeosStudio\Domain\Model\NodeTreeRule;
use Neos\ContentRepository\Core\Dimension\ContentDimensionId;
use Neos\ContentRepository\Core\Projection\ContentGraph\Filter\FindAncestorNodesFilter;
use Neos\ContentRepository\Core\Projection\ContentGraph\Filter\FindClosestNodeFilter;
use Neos\ContentRepository\Core\Projection\ContentGraph\Node;
use Neos\ContentRepository\Core\SharedModel\ContentRepository\ContentRepositoryId;
use Neos\ContentRepository\Core\SharedModel\Node\NodeAggregateId;
use Neos\ContentRepository\Core\SharedModel\Workspace\WorkspaceName;
use Neos\ContentRepositoryRegistry\ContentRepositoryRegistry;
use Neos\Flow\Annotations as Flow;
use Neos\Neos\Domain\Model\User;
use Neos\Neos\Domain\Model\UserId;
use Neos\Neos\Domain\Model\WorkspaceClassification;
use Neos\Neos\Domain\NodeLabel\NodeLabelGeneratorInterface;
use Neos\Neos\Domain\Repository\SiteRepository;
use Neos\Neos\Domain\Service\NodeTypeNameFactory;
use Neos\Neos\Domain\Service\UserService;
use Neos\Neos\Domain\Service\WorkspaceService;

/**
 * Translates between what people type and what an access role stores
 *
 * A role stores user IDs and node aggregate IDs. The command line and the
 * export file speak in usernames, site node names, workspace names and
 * dimension values instead - names that mean the same thing on every
 * installation of the same project. This resolves them, and checks that a
 * name a role is about to be given exists: a typo in a site name would
 * otherwise silently become a role that allows nothing.
 *
 * Only names that are NEW to a role are checked. A role whose site was
 * removed since keeps the name, and changing the role's label must not fail
 * because of it.
 */
#[Flow\Scope('singleton')]
final readonly class AccessRoleReferences
{
    public const AUTHENTICATION_PROVIDER = 'Neos.Neos:Backend';

    public function __construct(
        private UserService $userService,
        private SiteRepository $siteRepository,
        private WorkspaceService $workspaceService,
        private ContentRepositoryRegistry $contentRepositoryRegistry,
        private NodeLabelGeneratorInterface $nodeLabelGenerator,
    ) {
    }

    /**
     * Backend users by username. A pattern with * or ? matches every backend
     * username it fits, as in ./flow user:addrole.
     *
     * @return list<UserId> empty if nothing matches
     */
    public function userIdsByUsername(string $usernameOrPattern): array
    {
        if (!str_contains($usernameOrPattern, '*') && !str_contains($usernameOrPattern, '?')) {
            $user = $this->userService->getUser($usernameOrPattern, self::AUTHENTICATION_PROVIDER);

            return $user !== null ? [$user->getId()] : [];
        }

        $userIds = [];
        /** @var User $user */
        foreach ($this->userService->getUsers() as $user) {
            $username = $this->userService->getUsername($user, self::AUTHENTICATION_PROVIDER);
            if ($username !== null && fnmatch($usernameOrPattern, $username)) {
                $userIds[] = $user->getId();
            }
        }

        return $userIds;
    }

    /**
     * The backend username of a user, or the ID itself if the user has no
     * backend account (any more) - an export must not lose the entry.
     */
    public function usernameOf(string $userId): string
    {
        $user = $this->userService->findUserById(UserId::fromString($userId));
        if ($user === null) {
            return $userId;
        }

        return $this->userService->getUsername($user, self::AUTHENTICATION_PROVIDER) ?? $userId;
    }

    public function userLabelOf(string $userId): string
    {
        return $this->userService->findUserById(UserId::fromString($userId))?->getLabel() ?? '';
    }

    /**
     * The problems with names $constraints mentions that $previous didn't:
     * sites that don't exist, workspaces that don't exist or are personal,
     * dimensions or dimension values the content repository doesn't know.
     *
     * @return list<string>
     */
    public function problemsWithNewNames(
        AccessRoleConstraints $constraints,
        ?AccessRoleConstraints $previous,
        ContentRepositoryId $contentRepositoryId,
    ): array {
        $problems = [];

        foreach (array_diff($constraints->siteNodeNames, $previous->siteNodeNames ?? []) as $siteNodeName) {
            if ($this->siteRepository->findOneByNodeName($siteNodeName) === null) {
                $problems[] = sprintf('There is no site "%s"', $siteNodeName);
            }
        }

        $contentRepository = $this->contentRepositoryRegistry->get($contentRepositoryId);
        foreach (array_diff($constraints->workspaceNames, $previous->workspaceNames ?? []) as $workspaceName) {
            $name = WorkspaceName::tryFromString($workspaceName);
            if ($name === null || $contentRepository->findWorkspaceByName($name) === null) {
                $problems[] = sprintf('There is no workspace "%s"', $workspaceName);
                continue;
            }
            $classification = $this->workspaceService->getWorkspaceMetadata($contentRepositoryId, $name)->classification;
            if ($classification === WorkspaceClassification::PERSONAL) {
                $problems[] = sprintf('"%s" is a personal workspace; roles name shared and root workspaces, the own personal workspace is a switch of its own', $workspaceName);
            }
        }

        $dimensionSource = $contentRepository->getContentDimensionSource();
        foreach ($constraints->dimensionValues as $dimensionId => $values) {
            $dimension = $dimensionSource->getDimension(new ContentDimensionId($dimensionId));
            if ($dimension === null) {
                $problems[] = sprintf('There is no dimension "%s"', $dimensionId);
                continue;
            }
            foreach (array_diff($values, $previous->dimensionValues[$dimensionId] ?? []) as $value) {
                if ($dimension->getValue($value) === null) {
                    $problems[] = sprintf('The dimension "%s" has no value "%s"', $dimensionId, $value);
                }
            }
        }

        $previousRuleNodes = array_map(static fn (NodeTreeRule $rule) => $rule->nodeAggregateId, $previous->nodeTreeRules ?? []);
        foreach ($constraints->nodeTreeRules as $rule) {
            if (in_array($rule->nodeAggregateId, $previousRuleNodes, true)) {
                continue;
            }
            if ($this->findDocument($contentRepositoryId, $rule->nodeAggregateId) === null) {
                $problems[] = sprintf('There is no page "%s" in the live workspace', $rule->nodeAggregateId);
            }
        }

        return $problems;
    }

    /**
     * A page-tree rule for a document, labelled the way the Studio's role
     * editor labels it: the page's title, and its titles from the site down
     * as the path.
     */
    public function ruleFor(
        ContentRepositoryId $contentRepositoryId,
        string $nodeAggregateId,
        string $mode,
        bool $includeDescendants,
    ): ?NodeTreeRule {
        $document = $this->findDocument($contentRepositoryId, $nodeAggregateId);
        if ($document === null) {
            return null;
        }
        [$node, $ancestors, $siteNode] = $document;
        $labels = array_map($this->nodeLabelGenerator->getLabel(...), [...array_reverse($ancestors), $node]);

        return NodeTreeRule::create(
            $mode,
            $siteNode?->name->value ?? '',
            $node->aggregateId->value,
            $this->nodeLabelGenerator->getLabel($node),
            implode(' / ', $labels),
            $includeDescendants,
        );
    }

    /**
     * The document in the live workspace, in the first dimension it exists
     * in, with its ancestors up to and including the site (nearest first).
     *
     * @return array{0: Node, 1: list<Node>, 2: ?Node}|null
     */
    private function findDocument(ContentRepositoryId $contentRepositoryId, string $nodeAggregateId): ?array
    {
        $aggregateId = NodeAggregateId::tryFromString($nodeAggregateId);
        if ($aggregateId === null) {
            return null;
        }
        $contentRepository = $this->contentRepositoryRegistry->get($contentRepositoryId);
        $aggregate = $contentRepository->getContentGraph(WorkspaceName::forLive())->findNodeAggregateById($aggregateId);
        if ($aggregate === null) {
            return null;
        }
        $nodeType = $contentRepository->getNodeTypeManager()->getNodeType($aggregate->nodeTypeName);
        if ($nodeType === null || !$nodeType->isOfType(NodeTypeNameFactory::NAME_DOCUMENT)) {
            return null;
        }
        foreach ($aggregate->coveredDimensionSpacePoints as $dimensionSpacePoint) {
            $subgraph = $contentRepository->getContentSubgraph(WorkspaceName::forLive(), $dimensionSpacePoint);
            $node = $subgraph->findNodeById($aggregateId);
            if ($node === null) {
                continue;
            }
            $siteNode = $subgraph->findClosestNode($aggregateId, FindClosestNodeFilter::create(nodeTypes: NodeTypeNameFactory::NAME_SITE));
            $ancestors = [];
            if ($siteNode !== null && !$siteNode->aggregateId->equals($aggregateId)) {
                foreach ($subgraph->findAncestorNodes($aggregateId, FindAncestorNodesFilter::create()) as $ancestor) {
                    $ancestors[] = $ancestor;
                    if ($ancestor->aggregateId->equals($siteNode->aggregateId)) {
                        break;
                    }
                }
            }

            return [$node, $ancestors, $siteNode];
        }

        return null;
    }
}
