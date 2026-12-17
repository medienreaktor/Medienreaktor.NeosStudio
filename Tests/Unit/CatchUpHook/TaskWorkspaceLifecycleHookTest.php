<?php

declare(strict_types=1);

namespace Medienreaktor\NeosStudio\Tests\Unit\CatchUpHook;

use Doctrine\DBAL\Connection;
use Medienreaktor\NeosStudio\CatchUpHook\TaskWorkspaceLifecycleHook;
use Medienreaktor\NeosStudio\Domain\Repository\TaskCommentRepository;
use Medienreaktor\NeosStudio\Domain\Repository\TaskWorkspaceRepository;
use Medienreaktor\NeosStudio\Service\NotificationService;
use Neos\ContentRepository\Core\EventStore\EventInterface;
use Neos\ContentRepository\Core\Feature\WorkspaceModification\Event\WorkspaceWasRemoved;
use Neos\ContentRepository\Core\Feature\WorkspacePublication\Event\WorkspaceWasPublished;
use Neos\ContentRepository\Core\SharedModel\ContentRepository\ContentRepositoryId;
use Neos\ContentRepository\Core\SharedModel\Workspace\ContentStreamId;
use Neos\ContentRepository\Core\SharedModel\Workspace\WorkspaceName;
use Neos\ContentRepository\Core\Subscription\SubscriptionStatus;
use Neos\EventStore\Model\Event;
use Neos\EventStore\Model\Event\EventData;
use Neos\EventStore\Model\Event\EventId;
use Neos\EventStore\Model\Event\EventType;
use Neos\EventStore\Model\Event\SequenceNumber;
use Neos\EventStore\Model\Event\StreamName;
use Neos\EventStore\Model\Event\Version;
use Neos\EventStore\Model\EventEnvelope;
use Neos\Neos\Domain\Service\WorkspaceService;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The task lifecycle reacts to new publishes and removals only. A replay
 * feeds the whole history again; its events took effect when they first
 * happened, so it must leave tasks, comments and notifications alone.
 */
final class TaskWorkspaceLifecycleHookTest extends TestCase
{
    private Connection&MockObject $dbal;
    private NotificationService&MockObject $notificationService;
    private TaskWorkspaceLifecycleHook $hook;

    protected function setUp(): void
    {
        $this->dbal = $this->createMock(Connection::class);
        $this->notificationService = $this->createMock(NotificationService::class);
        $this->hook = new TaskWorkspaceLifecycleHook(
            ContentRepositoryId::fromString('default'),
            new TaskWorkspaceRepository($this->dbal),
            new TaskCommentRepository($this->dbal),
            $this->notificationService,
            // Only read for the notification of a completed task, which
            // no test here gets to.
            (new \ReflectionClass(WorkspaceService::class))->newInstanceWithoutConstructor(),
        );
    }

    #[Test]
    public function aReplayTouchesNoTaskAndSendsNoNotification(): void
    {
        $this->dbal->expects($this->never())->method($this->anything());
        $this->notificationService->expects($this->never())->method($this->anything());

        $this->catchUp(SubscriptionStatus::BOOTING, $this->published('task-1'), $this->removed('task-2'));
    }

    #[Test]
    public function aLiveCatchUpRemovesTheTaskOfARemovedWorkspace(): void
    {
        $this->dbal->expects($this->exactly(2))->method('delete')->willReturnCallback(
            function (string $table, array $criteria): int {
                $this->assertSame('task-2', $criteria['workspace_name']);
                return 1;
            },
        );
        $this->notificationService->expects($this->never())->method('notifyUsers');

        $this->catchUp(SubscriptionStatus::ACTIVE, $this->removed('task-2'));
    }

    #[Test]
    public function aLiveCatchUpLooksUpTheTaskOfAFullyPublishedWorkspace(): void
    {
        // No task stored for it: nothing to complete, nobody to notify.
        $this->dbal->expects($this->once())->method('fetchAssociative')->willReturn(false);
        $this->notificationService->expects($this->never())->method('notifyUsers');

        $this->catchUp(SubscriptionStatus::ACTIVE, $this->published('task-1'));
    }

    #[Test]
    public function eventsOfAReplayDoNotCarryOverIntoTheNextCatchUp(): void
    {
        $this->dbal->expects($this->never())->method($this->anything());
        $this->notificationService->expects($this->never())->method($this->anything());

        // A replay that ends without onAfterCatchUp (it failed half way).
        $this->hook->onBeforeCatchUp(SubscriptionStatus::BOOTING);
        $this->event($this->removed('task-2'));
        // The next, live catch-up brings no workspace events of its own.
        $this->catchUp(SubscriptionStatus::ACTIVE);
    }

    private function catchUp(SubscriptionStatus $status, EventInterface ...$events): void
    {
        $this->hook->onBeforeCatchUp($status);
        foreach ($events as $event) {
            $this->event($event);
        }
        $this->hook->onAfterCatchUp();
    }

    private function event(EventInterface $event): void
    {
        $envelope = new EventEnvelope(
            new Event(EventId::create(), EventType::fromString($event::class), EventData::fromString('{}')),
            StreamName::fromString('Workspace:test'),
            Version::first(),
            SequenceNumber::fromInteger(1),
            new \DateTimeImmutable(),
        );
        $this->hook->onBeforeEvent($event, $envelope);
        $this->hook->onAfterEvent($event, $envelope);
    }

    private function published(string $workspaceName): WorkspaceWasPublished
    {
        return new WorkspaceWasPublished(
            WorkspaceName::fromString($workspaceName),
            WorkspaceName::forLive(),
            ContentStreamId::create(),
            ContentStreamId::create(),
            false,
        );
    }

    private function removed(string $workspaceName): WorkspaceWasRemoved
    {
        return new WorkspaceWasRemoved(WorkspaceName::fromString($workspaceName));
    }
}
