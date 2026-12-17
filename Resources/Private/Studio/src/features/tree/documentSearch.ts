import { useQuery } from '@tanstack/react-query'
import { DOCUMENT_NODE_TYPE, searchNodes } from '@/api/neos/endpoints/nodes'
import { isOfType, type NodeTypeMap } from '@/api/neos/endpoints/nodeTypes'
import { neosKeys } from '@/api/neos/keys'
import type { Node, NodeAddress } from '@/api/neos/schema'
import type { EffectiveAccess } from '@/api/studio/schema'
import { nodeAccessState } from '@/features/access/rules'
import { useDebouncedValue } from '@/hooks/use-debounced-value'

/**
 * The labels of the documents from the site down to a search hit, the hit's
 * own label last - from the ancestors it was read with. Empty until the
 * node types are known.
 */
export function documentBreadcrumb(
  node: Node,
  nodeTypes: NodeTypeMap | undefined,
): string[] {
  if (nodeTypes === undefined) return []
  const documents = (node.ancestors ?? []).filter((ancestor) =>
    isOfType(nodeTypes, ancestor.nodeType, DOCUMENT_NODE_TYPE),
  )
  return [...documents.map((ancestor) => ancestor.label).reverse(), node.label]
}

/**
 * Whether the account's access roles let a search hit show: searches do not
 * apply them, so hits inside branches a role hides are left out (pages that
 * are merely restricted stay), located by the ancestors each hit is read with.
 */
export function visibleToAccount(
  node: Node,
  access: EffectiveAccess | undefined,
  siteNodeName: string,
): boolean {
  return (
    nodeAccessState(
      access,
      [
        node.nodeAggregateId,
        ...(node.ancestors ?? []).map((ancestor) => ancestor.nodeAggregateId),
      ],
      siteNodeName,
    ) !== 'hidden'
  )
}

/** How many hits a search lists by default. */
export const DEFAULT_SEARCH_LIMIT = 50

/**
 * Search-as-you-type over the descendants of a site node: the term debounced
 * by 300 ms, searched once it has minLength characters (0: the first `limit`
 * nodes are listed before anything is typed). At most `limit` hits; `more`
 * tells that further nodes match.
 *
 * It finds targets for the reference editors and the link dialog, so the
 * account's access roles do not narrow it: a role says where its holder may
 * edit, and referencing or linking a node outside that area edits only the
 * node holding the reference - a category of the press section stays
 * pickable for someone who may edit just one branch. Hiding branches is for
 * the document tree and its search (see visibleToAccount).
 */
export function useDocumentSearch(
  siteNode: NodeAddress | null,
  term: string,
  nodeTypes: string,
  {
    minLength = 1,
    enabled = true,
    limit = DEFAULT_SEARCH_LIMIT,
  }: { minLength?: number; enabled?: boolean; limit?: number },
) {
  const debouncedTerm = useDebouncedValue(term.trim(), 300)

  const active =
    enabled && siteNode !== null && debouncedTerm.length >= minLength
  const query = useQuery({
    queryKey: neosKeys.nodes.descendants(siteNode, {
      nodeTypes,
      search: debouncedTerm,
      limit,
    }),
    // One more than listed, to tell whether further nodes match.
    queryFn: () => searchNodes(siteNode!, debouncedTerm, nodeTypes, limit + 1),
    enabled: active,
  })
  const data = active ? (query.data ?? []) : []
  return {
    hits: data.slice(0, limit),
    /** More nodes match than `hits` lists. */
    more: data.length > limit,
    /** The term is searched for, or still waiting for its debounce. */
    loading:
      (active && query.isPending) ||
      (enabled &&
        term.trim().length >= minLength &&
        term.trim() !== debouncedTerm),
    error: query.error,
  }
}
