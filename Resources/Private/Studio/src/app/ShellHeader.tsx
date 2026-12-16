import { useState } from 'react'
import { useActiveContentRepositoryId } from '@/api/neos/activeContentRepository'
import { useNodeVariants } from '@/api/neos/endpoints/nodes'
import type { Node, NodeAddress } from '@/api/neos/schema'
import type { EditingContext } from '@/app/useEditingContext'
import { SidebarTrigger } from '@/components/ui/sidebar'
import { PresenceAvatars } from '@/features/collaboration/PresenceAvatars'
import { HeaderActions } from '@/features/actions/HeaderActions'
import { CreateVariantDialog } from '@/features/dimensions/CreateVariantDialog'
import { DimensionSwitcher } from '@/features/dimensions/DimensionSwitcher'
import { HistoryButtons } from '@/features/history/HistoryButtons'
import type { HistoryLocation } from '@/features/history/location'
import { ModalLauncher } from '@/features/modals/ModalLauncher'
import { PreviewButton } from '@/features/preview/PreviewButton'
import { PreviewToolbar } from '@/features/preview/PreviewPane'
import { PublicPageButton } from '@/features/preview/PublicPageButton'
import { ShareButton } from '@/features/sharing/ShareButton'
import { SiteSwitcher } from '@/features/sites/SiteSwitcher'
import { PublishReviewButton } from '@/features/workspaces/PublishReviewButton'
import { SyncWorkspaceButton } from '@/features/workspaces/SyncWorkspaceButton'
import { WorkspaceSwitcher } from '@/features/workspaces/WorkspaceSwitcher'

/**
 * The bar over the main area: the site, dimension and workspace switchers,
 * the preview's controls, undo/redo, the registered header actions and the
 * publish entry point - plus the dialog for creating a document variant the
 * dimension switcher opens.
 */
export function ShellHeader({
  editing,
  document,
  onSelectSite,
  onChangeDimension,
  onVariantCreated,
  onReload,
  onSwitchEditingContext,
  onNavigate,
  onReveal,
}: {
  editing: EditingContext
  /** The selected document. */
  document: Node | null
  onSelectSite: (nodeName: string) => void
  onChangeDimension: (point: string) => void
  /** A variant of the document now exists in this point - switch to it. */
  onVariantCreated: (point: string) => void
  /** Reload the preview, the trees and the inspector together. */
  onReload: () => void
  onSwitchEditingContext: (workspaceName: string | null) => void
  onNavigate: (address: NodeAddress, workspaceName: string) => void
  /** Show where an undo/redo took effect. */
  onReveal: (location: HistoryLocation) => void
}) {
  const {
    sites,
    site,
    workspaces,
    personalWorkspace,
    activeWorkspace,
    baseTargets,
    contentRepository,
    dimensions,
    allowedEditablePoints,
    dimensionSpacePoint,
  } = editing
  // Set when the user picked a dimension the selected document does not exist
  // in - the create-variant dialog is open for this target point.
  const [variantRequest, setVariantRequest] = useState<string | null>(null)
  // Where the selected document exists; drives the switcher's muted "+" items.
  const { data: documentVariants } = useNodeVariants(document)
  const contentRepositoryId = useActiveContentRepositoryId()

  return (
    // Fixed height so the bar does not jump as the switchers and workspace
    // buttons resolve and render after load.
    <header className="@container flex h-13 shrink-0 items-center justify-between gap-3.5 border-b px-3.5">
      <div className="flex items-center gap-3">
        <div className="flex items-center gap-1">
          <SidebarTrigger />
          <ModalLauncher />
        </div>
        {sites.length > 0 && activeWorkspace && dimensionSpacePoint && (
          <SiteSwitcher
            sites={sites}
            workspaceName={activeWorkspace.name}
            dimensionSpacePoint={dimensionSpacePoint}
            value={site?.nodeName ?? null}
            onChange={onSelectSite}
          />
        )}
        {dimensions.length > 0 && dimensionSpacePoint && (
          <DimensionSwitcher
            dimensions={dimensions}
            // The configuration's full set, so values it rules out still read
            // as "does not exist" - the access-restricted ones render locked
            // instead.
            allowedPoints={contentRepository?.dimensionSpacePoints ?? []}
            permittedPoints={allowedEditablePoints}
            value={dimensionSpacePoint}
            documentCoverage={
              document
                ? documentVariants?.meta.coveredDimensionSpacePoints
                : undefined
            }
            onCreateVariant={setVariantRequest}
            onChange={onChangeDimension}
          />
        )}
        {/* Public page + Preview + Share as one split button; gap-px splits
            the segments with a hairline of header background. */}
        {document && (
          <div className="flex gap-px">
            <PublicPageButton document={document} className="rounded-r-none" />
            <PreviewButton document={document} className="rounded-none" />
            <ShareButton document={document} className="rounded-l-none" />
          </div>
        )}

        <PreviewToolbar document={document} onReload={onReload} />
      </div>
      <div className="flex items-center gap-2">
        {contentRepositoryId && activeWorkspace && (
          <HistoryButtons
            workspace={{
              contentRepositoryId,
              workspaceName: activeWorkspace.name,
            }}
            document={document}
            onApplied={onReload}
            onReveal={onReveal}
          />
        )}
        <HeaderActions
          document={document}
          workspaceName={activeWorkspace?.name ?? null}
        />
        <PresenceAvatars />
        {personalWorkspace && activeWorkspace && baseTargets.length > 0 && (
          <WorkspaceSwitcher
            personalWorkspace={personalWorkspace}
            activeWorkspace={activeWorkspace}
            targets={baseTargets}
            onSwitchEditingContext={onSwitchEditingContext}
          />
        )}
        {activeWorkspace && (
          <>
            <SyncWorkspaceButton workspaceName={activeWorkspace.name} />
            <PublishReviewButton
              workspaces={workspaces}
              activeWorkspace={activeWorkspace}
              onNavigate={onNavigate}
            />
          </>
        )}
      </div>

      {variantRequest && document && activeWorkspace && (
        <CreateVariantDialog
          document={document}
          targetPoint={variantRequest}
          dimensions={dimensions}
          workspaceName={activeWorkspace.name}
          onCancel={() => setVariantRequest(null)}
          onCreated={(point) => {
            setVariantRequest(null)
            onVariantCreated(point)
          }}
        />
      )}
    </header>
  )
}
