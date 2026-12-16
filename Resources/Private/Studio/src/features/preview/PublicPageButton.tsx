import { isNotFound } from '@/api/http/errors'
import { useNode } from '@/api/neos/endpoints/nodes'
import type { Node } from '@/api/neos/schema'
import { Button } from '@/components/ui/button'
import { config } from '@/config'
import { translate as t } from '@/lib/i18n'

/** Window name of the public page tab, kept apart from the preview's. */
const PUBLIC_PAGE_WINDOW_NAME = 'neos-studio-public-page'

/**
 * Topbar button opening the selected document under its public url - the one
 * visitors see, to be copied and handed on - from whichever workspace it is
 * edited in. The server redirects to the live url and leaves the answer to
 * Neos: what visitors get there, the 404 of a hidden page included, is what
 * the editor should see too.
 *
 * Only a page that exists in live has such a url, so the button asks for the
 * document in live and is disabled when it isn't there (never published, or
 * not in this dimension yet). Only that answer disables it: while the read is
 * pending or failed otherwise, the link stays usable. A publish refreshes the
 * base workspace's node reads, which enables the button right away.
 *
 * A window name of its own, for the reasons {@see PreviewButton} gives, and
 * apart from the preview's, so the two can be compared side by side.
 */
export function PublicPageButton({
  document,
  className,
}: {
  document: Node
  /** E.g. the rounded-corner overrides of a split-button segment. */
  className?: string
}) {
  const live = useNode(
    { ...document, workspaceName: 'live' },
    document.workspaceName !== 'live',
  )
  const icon = <i className="fas fa-fw fa-globe" aria-hidden />

  if (isNotFound(live.error)) {
    const hint = t(
      'preview.publicPageUnpublished',
      'Only published pages have a public URL',
    )
    // The disabled button takes no pointer events, so the hint sits on a
    // wrapper that does.
    return (
      <span className="inline-flex cursor-not-allowed" title={hint}>
        <Button
          variant="secondary"
          size="icon"
          className={className}
          disabled
          aria-label={hint}
        >
          {icon}
        </Button>
      </span>
    )
  }

  const label = t('preview.openPublicPage', 'Open the public page in a new tab')
  const href = `${config.previewBase}/live?${new URLSearchParams({
    contentRepositoryId: document.contentRepositoryId,
    dimensionSpacePoint: document.dimensionSpacePoint,
    nodeAggregateId: document.nodeAggregateId,
  })}`
  return (
    <Button
      asChild
      variant="secondary"
      size="icon"
      className={className}
      title={label}
      aria-label={label}
    >
      <a href={href} target={PUBLIC_PAGE_WINDOW_NAME}>
        {icon}
      </a>
    </Button>
  )
}
