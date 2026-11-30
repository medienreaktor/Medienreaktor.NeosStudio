<?php

declare(strict_types=1);

namespace Medienreaktor\NeosStudio\Tests\Unit\Service;

use Medienreaktor\NeosStudio\Service\AccessControlService;
use Neos\ContentRepository\Core\DimensionSpace\DimensionSpacePoint;
use Neos\ContentRepository\Core\DimensionSpace\OriginDimensionSpacePoint;
use Neos\ContentRepository\Core\Feature\NodeModification\Dto\SerializedPropertyValues;
use Neos\ContentRepository\Core\Infrastructure\Property\PropertyConverter;
use Neos\ContentRepository\Core\NodeType\NodeTypeManager;
use Neos\ContentRepository\Core\NodeType\NodeTypeName;
use Neos\ContentRepository\Core\Projection\ContentGraph\ContentSubgraphInterface;
use Neos\ContentRepository\Core\Projection\ContentGraph\Node;
use Neos\ContentRepository\Core\Projection\ContentGraph\Nodes;
use Neos\ContentRepository\Core\Projection\ContentGraph\NodeTags;
use Neos\ContentRepository\Core\Projection\ContentGraph\PropertyCollection;
use Neos\ContentRepository\Core\Projection\ContentGraph\Timestamps;
use Neos\ContentRepository\Core\Projection\ContentGraph\VisibilityConstraints;
use Neos\ContentRepository\Core\SharedModel\ContentRepository\ContentRepositoryId;
use Neos\ContentRepository\Core\SharedModel\Node\NodeAggregateClassification;
use Neos\ContentRepository\Core\SharedModel\Node\NodeAggregateId;
use Neos\ContentRepository\Core\SharedModel\Node\NodeName;
use Neos\ContentRepository\Core\SharedModel\Workspace\WorkspaceName;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Serializer;

/**
 * The chain page-tree rules are evaluated against. Content follows its page:
 * a content element's chain starts at the document it sits on, so a rule for
 * exactly one page covers what is on that page. Getting this wrong is
 * invisible until an editor with a "this page only" rule cannot touch a
 * single text on it.
 *
 * The client mirrors this (features/access/rules.ts, documentIdPath); changes
 * here need to land there too.
 */
final class AccessControlServiceTest extends TestCase
{
    private const SITE = 'site';
    private const PAGE = 'page';
    private const SUB_PAGE = 'sub-page';
    private const MAIN = 'main';
    private const SECTION = 'section';
    private const TEXT = 'text';

    #[Test]
    public function aDocumentIsFollowedByItsAncestorDocuments(): void
    {
        [$idPath, $siteNodeName] = $this->service()->nodeContext($this->subgraph(), NodeAggregateId::fromString(self::SUB_PAGE));

        self::assertSame([self::SUB_PAGE, self::PAGE, self::SITE], $idPath);
        self::assertSame(self::SITE, $siteNodeName);
    }

    #[Test]
    public function contentStartsAtThePageItSitsOn(): void
    {
        [$idPath, $siteNodeName] = $this->service()->nodeContext($this->subgraph(), NodeAggregateId::fromString(self::TEXT));

        self::assertSame([self::PAGE, self::SITE], $idPath, 'neither the text nor the section nor the main collection is part of the chain');
        self::assertSame(self::SITE, $siteNodeName);
    }

    #[Test]
    public function aContentCollectionIsContentToo(): void
    {
        [$idPath] = $this->service()->nodeContext($this->subgraph(), NodeAggregateId::fromString(self::MAIN));

        self::assertSame([self::PAGE, self::SITE], $idPath);
    }

    #[Test]
    public function theSiteNodeIsItsOwnChain(): void
    {
        [$idPath, $siteNodeName] = $this->service()->nodeContext($this->subgraph(), NodeAggregateId::fromString(self::SITE));

        self::assertSame([self::SITE], $idPath);
        self::assertSame(self::SITE, $siteNodeName);
    }

    #[Test]
    public function aNodeOfAnUnknownTypeCountsAsADocument(): void
    {
        [$idPath] = $this->service()->nodeContext($this->subgraph(), NodeAggregateId::fromString('legacy'));

        self::assertSame(['legacy', self::PAGE, self::SITE], $idPath);
    }

    #[Test]
    public function theSecondAskIsAnsweredFromTheFirstWalk(): void
    {
        $service = $this->service();
        $subgraph = $this->subgraph();

        $first = $service->nodeContext($subgraph, NodeAggregateId::fromString(self::TEXT));
        $second = $service->nodeContext($subgraph, NodeAggregateId::fromString(self::TEXT));
        $page = $service->nodeContext($subgraph, NodeAggregateId::fromString(self::PAGE));

        self::assertSame($first, $second);
        self::assertSame([[self::PAGE, self::SITE], self::SITE], $page);
    }

    private function service(): AccessControlService
    {
        return new class extends AccessControlService {
            protected function nodeTypeManager(ContentRepositoryId $contentRepositoryId): NodeTypeManager
            {
                return NodeTypeManager::createFromArrayConfiguration([
                    'Neos.Neos:Sites' => [],
                    'Neos.Neos:Document' => ['abstract' => true],
                    'Neos.Neos:ContentCollection' => [],
                    'Neos.Neos:Content' => ['abstract' => true],
                    'Vendor:Page' => ['superTypes' => ['Neos.Neos:Document' => true]],
                    'Vendor:Section' => ['superTypes' => ['Neos.Neos:ContentCollection' => true]],
                    'Vendor:Text' => ['superTypes' => ['Neos.Neos:Content' => true]],
                ]);
            }
        };
    }

    /**
     * sites (root) > site > page > main > section > text, with sub-page below
     * page and a node of a type the manager does not know ("legacy") below
     * page as well.
     */
    private function subgraph(): ContentSubgraphInterface
    {
        $nodes = [
            'sites' => $this->node('sites', 'Neos.Neos:Sites', NodeAggregateClassification::CLASSIFICATION_ROOT),
            self::SITE => $this->node(self::SITE, 'Vendor:Page'),
            self::PAGE => $this->node(self::PAGE, 'Vendor:Page'),
            self::SUB_PAGE => $this->node(self::SUB_PAGE, 'Vendor:Page'),
            self::MAIN => $this->node(self::MAIN, 'Neos.Neos:ContentCollection', NodeAggregateClassification::CLASSIFICATION_TETHERED),
            self::SECTION => $this->node(self::SECTION, 'Vendor:Section'),
            self::TEXT => $this->node(self::TEXT, 'Vendor:Text'),
            'legacy' => $this->node('legacy', 'Vendor:Gone'),
        ];
        $parents = [
            self::SITE => 'sites',
            self::PAGE => self::SITE,
            self::SUB_PAGE => self::PAGE,
            self::MAIN => self::PAGE,
            self::SECTION => self::MAIN,
            self::TEXT => self::SECTION,
            'legacy' => self::PAGE,
        ];

        $subgraph = $this->createStub(ContentSubgraphInterface::class);
        $subgraph->method('getContentRepositoryId')->willReturn(ContentRepositoryId::fromString('default'));
        $subgraph->method('getWorkspaceName')->willReturn(WorkspaceName::forLive());
        $subgraph->method('getDimensionSpacePoint')->willReturn(DimensionSpacePoint::createWithoutDimensions());
        $subgraph->method('findNodeById')->willReturnCallback(static fn (NodeAggregateId $id) => $nodes[$id->value] ?? null);
        $subgraph->method('findAncestorNodes')->willReturnCallback(static function (NodeAggregateId $id) use ($nodes, $parents): Nodes {
            $ancestors = [];
            for ($current = $parents[$id->value] ?? null; $current !== null; $current = $parents[$current] ?? null) {
                $ancestors[] = $nodes[$current];
            }

            return Nodes::fromArray($ancestors);
        });

        return $subgraph;
    }

    private function node(string $id, string $nodeTypeName, NodeAggregateClassification $classification = NodeAggregateClassification::CLASSIFICATION_REGULAR): Node
    {
        $now = new \DateTimeImmutable('2026-11-30 12:00:00', new \DateTimeZone('UTC'));

        return Node::create(
            ContentRepositoryId::fromString('default'),
            WorkspaceName::forLive(),
            DimensionSpacePoint::createWithoutDimensions(),
            NodeAggregateId::fromString($id),
            OriginDimensionSpacePoint::createWithoutDimensions(),
            $classification,
            NodeTypeName::fromString($nodeTypeName),
            new PropertyCollection(SerializedPropertyValues::fromArray([]), new PropertyConverter(new Serializer([], []))),
            NodeName::fromString($id),
            NodeTags::createEmpty(),
            Timestamps::create($now, $now, null, null),
            VisibilityConstraints::createEmpty(),
        );
    }
}
