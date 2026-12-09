<?php

declare(strict_types=1);

namespace Medienreaktor\NeosStudio\Tests\Unit\Service;

use Medienreaktor\NeosStudio\Domain\Model\AccessRole;
use Medienreaktor\NeosStudio\Domain\Model\AccessRoleConstraints;
use Medienreaktor\NeosStudio\Domain\Model\NodeTreeRule;
use Medienreaktor\NeosStudio\Service\AccessRoleChange;
use Medienreaktor\NeosStudio\Service\AccessRoleExchange;
use Neos\Neos\Domain\Model\UserId;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * What an import counts as a change. An update that differs in nothing must
 * be empty - otherwise every import of an unchanged export rewrites every
 * role, and a dry run can't tell anyone whether two installations match.
 */
final class AccessRoleChangeTest extends TestCase
{
    private const JANE = 'b6f5bd4c-2a1e-4c7f-9a1e-6f2d6b1f0a01';
    private const JOHN = 'b6f5bd4c-2a1e-4c7f-9a1e-6f2d6b1f0a02';

    #[Test]
    public function anUpdateMatchingTheStoredRoleIsEmpty(): void
    {
        $role = $this->role(AccessRoleConstraints::create(siteNodeNames: ['uk']));

        $change = AccessRoleChange::update($role, 'UK editors', 'For the UK', AccessRoleConstraints::create(siteNodeNames: ['uk']), true, [UserId::fromString(self::JANE)], [self::JANE]);

        self::assertTrue($change->isEmpty());
        self::assertNull($change->constraints);
        self::assertNull($change->members);
    }

    #[Test]
    public function anUpdateCarriesOnlyWhatDiffers(): void
    {
        $role = $this->role(AccessRoleConstraints::create(siteNodeNames: ['uk']));

        $change = AccessRoleChange::update(
            $role,
            'UK editors',
            'For the UK',
            AccessRoleConstraints::create(siteNodeNames: ['uk', 'us'], allowPublishToLive: false),
            false,
            [UserId::fromString(self::JANE), UserId::fromString(self::JOHN)],
            [self::JANE],
        );

        self::assertFalse($change->isEmpty());
        self::assertNull($change->label);
        self::assertNull($change->description);
        self::assertFalse($change->active);
        self::assertSame(['uk', 'us'], $change->constraints?->siteNodeNames);
        self::assertSame(['deactivated', 'siteNodeNames', 'allowPublishToLive', 'members (+1, -0)'], $change->differences);
    }

    #[Test]
    public function membersInAnotherOrderAreNoChange(): void
    {
        $role = $this->role(AccessRoleConstraints::unrestricted());

        $change = AccessRoleChange::update($role, 'UK editors', 'For the UK', AccessRoleConstraints::unrestricted(), true, [UserId::fromString(self::JOHN), UserId::fromString(self::JANE)], [self::JANE, self::JOHN]);

        self::assertTrue($change->isEmpty());
    }

    #[Test]
    public function theExportedShapeReadsBackAsTheSameConstraints(): void
    {
        $constraints = AccessRoleConstraints::create(
            siteNodeNames: ['uk'],
            nodeTreeRules: [NodeTreeRule::create(NodeTreeRule::MODE_DENY, 'uk', 'some-page', 'Page', 'UK / Page', false)],
            dimensionValues: ['language' => ['en', 'de']],
            workspaceNames: ['live'],
            allowPersonalWorkspace: false,
            allowPublishToLive: false,
            capabilities: ['deleteNodes' => false],
        );

        $readBack = AccessRoleConstraints::fromArray(AccessRoleExchange::constraintsToArray($constraints));

        self::assertSame($constraints->toJsonString(), $readBack->toJsonString());
    }

    #[Test]
    public function anUnrestrictedRoleExportsWithoutMaps(): void
    {
        $array = AccessRoleExchange::constraintsToArray(AccessRoleConstraints::unrestricted());

        // Plain arrays, not objects: YAML writes them as [] instead of a PHP object tag
        self::assertSame([], $array['dimensionValues']);
        self::assertSame([], $array['capabilities']);
    }

    private function role(AccessRoleConstraints $constraints): AccessRole
    {
        $now = new \DateTimeImmutable();

        return new AccessRole('role-id', 'uk-editors', 'UK editors', 'For the UK', $constraints, true, $now, $now);
    }
}
