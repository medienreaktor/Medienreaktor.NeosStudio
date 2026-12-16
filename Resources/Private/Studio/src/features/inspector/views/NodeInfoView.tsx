import { parseDimensionSpacePoint, type Node } from '@/api/neos/schema'
import { Button } from '@/components/ui/button'
import { toast } from '@/components/ui/toast'
import { copyText } from '@/lib/clipboard'
import { interfaceLocale, translate as t } from '@/lib/i18n'
import type { InspectorViewComponent } from './registry'

export const NODE_INFO_VIEW = 'Neos.Neos/Inspector/Views/NodeInfoView'

/**
 * The node's address as Neos core serializes it (NodeAddress::toJson, the
 * classic UI's context path) - what integrators copy into CLI commands and
 * debugging sessions.
 */
function serializedNodeAddress(node: Node): string {
  return JSON.stringify({
    contentRepositoryId: node.contentRepositoryId,
    workspaceName: node.workspaceName,
    dimensionSpacePoint: parseDimensionSpacePoint(node.dimensionSpacePoint),
    aggregateId: node.nodeAggregateId,
  })
}

/**
 * The classic UI's node metadata widget (Neos.Neos:Document ships it in the
 * document group): creation and modification timestamps, identifier, address
 * and type of the inspected node. Values select on click for easy copying;
 * the node type has a dedicated copy button like the original.
 */
export const NodeInfoView: InspectorViewComponent = ({ node }) => {
  const dateText = (value: string | null | undefined): string =>
    value
      ? new Date(value).toLocaleString(interfaceLocale)
      : t('view.unavailable', 'unavailable')

  const copyNodeType = (event: React.MouseEvent<HTMLElement>) => {
    copyText(node.nodeType, event.currentTarget).then(
      () =>
        toast.success(
          t('view.copiedNodeType', 'Copied node type to clipboard'),
        ),
      () => toast.error(t('view.copyFailed', 'Could not copy to clipboard')),
    )
  }

  return (
    <dl className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1.5 type-small">
      <InfoRow label={t('view.created', 'Created')}>
        {dateText(node.timestamps.created)}
      </InfoRow>
      <InfoRow label={t('view.lastModification', 'Last modification')}>
        {dateText(node.timestamps.lastModified)}
      </InfoRow>
      <InfoRow label={t('view.identifier', 'Identifier')}>
        {node.nodeAggregateId}
      </InfoRow>
      <InfoRow label={t('view.nodeAddress', 'Node address')}>
        {serializedNodeAddress(node)}
      </InfoRow>
      {node.name && (
        <InfoRow label={t('view.name', 'Name')}>{node.name}</InfoRow>
      )}
      <InfoRow label={t('view.type', 'Type')}>
        <span className="flex items-start gap-1">
          <span className="min-w-0 break-all">{node.nodeType}</span>
          <Button
            type="button"
            variant="ghost"
            size="icon-xs"
            title={t('view.copyNodeType', 'Copy node type to clipboard')}
            aria-label={t('view.copyNodeType', 'Copy node type to clipboard')}
            className="-my-1 shrink-0"
            onClick={copyNodeType}
          >
            <i className="fas fa-copy" aria-hidden />
          </Button>
        </span>
      </InfoRow>
    </dl>
  )
}

function InfoRow({
  label,
  children,
}: {
  label: string
  children: React.ReactNode
}) {
  return (
    <>
      <dt className="text-muted-foreground">{label}</dt>
      <dd
        className="min-w-0 cursor-pointer break-all text-foreground select-all"
        title={t('view.clickToSelect', 'Click to select')}
      >
        {children}
      </dd>
    </>
  )
}
