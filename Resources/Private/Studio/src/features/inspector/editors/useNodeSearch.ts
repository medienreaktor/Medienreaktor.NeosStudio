import { useEffect, useMemo } from 'react'
import { dataSourceSelectOptions } from '@/api/neos/endpoints/dataSourceOptions'
import { useDataSource } from '@/api/neos/endpoints/dataSources'
import { useNodeTypes } from '@/api/neos/endpoints/nodeTypes'
import { editingSiteNode } from '@/api/neos/endpoints/sites'
import type { NodeAddress } from '@/api/neos/schema'
import { useStudio } from '@/app/StudioContext'
import { faClassName } from '@/components/ui/icon'
import { toast } from '@/components/ui/toast'
import {
  DEFAULT_SEARCH_LIMIT,
  documentBreadcrumb,
  useDocumentSearch,
} from '@/features/tree/documentSearch'
import { resolveNodeTypeIconClass } from '@/features/tree/nodeTypeIcon'
import { translate } from '@/lib/i18n'
import { nodeTypesFilter } from './editorOptions'
import type { ReferenceOption } from './ReferencePicker'

/** One pickable node: a search hit, or a data source option. */
export type NodeSearchHit = Pick<
  ReferenceOption,
  'id' | 'label' | 'iconClass' | 'secondary' | 'group' | 'disabled'
>

export interface NodeSearchParams {
  /** What is typed. */
  searchTerm: string
  /**
   * A node in the subgraph (workspace and dimensions) to search, usually
   * the edited node. Without one: the active workspace and the selected
   * document's dimensions. The site searched is the active one.
   */
  nodeAddress?: NodeAddress
  /**
   * The node types to find, a list or a comma-separated string in Neos'
   * NodeTypeCriteria syntax ("Neos.Neos:Document,!Acme:Folder"); documents
   * by default.
   */
  nodeTypes?: string | readonly string[]
  /** How many hits to list at most; 50 by default. */
  limit?: number
  /**
   * @deprecated Ignored: the nodes are listed as soon as the search is
   * enabled, and typing narrows them. Use `limit` to cap the list.
   */
  threshold?: number
  /**
   * Offer a data source's options instead of searching: their values are
   * node aggregate ids, filtered by label as typed.
   */
  dataSourceIdentifier?: string
  dataSourceAdditionalData?: Record<string, unknown>
  dataSourceDisableCaching?: boolean
  /** False searches and loads nothing, e.g. while the picker is closed. */
  enabled?: boolean
}

export interface NodeSearch {
  hits: NodeSearchHit[]
  /** A search is running, or waiting for its debounce. */
  loading: boolean
  /**
   * A note to show below the hits, or null: that more nodes match than
   * listed, and typing narrows them.
   */
  hint: string | null
  /** Every data source option, unfiltered - the labels of values that are no node. */
  dataSourceOptions: NodeSearchHit[]
}

/**
 * The search behind NodePicker and the reference editors: fulltext over the
 * active site's nodes in the subgraph of `nodeAddress`. The first `limit`
 * nodes are listed before anything is typed, and every keystroke narrows
 * them after a 300 ms pause - each hit with its node type's icon and its
 * breadcrumb. Or a data source's options, filtered by label. Access roles do
 * not narrow the hits (see useDocumentSearch).
 */
export function useNodeSearch(params: NodeSearchParams): NodeSearch {
  const { searchTerm, nodeAddress, enabled = true } = params
  const { data: nodeTypes } = useNodeTypes()
  const { site, workspaceName, selectedDocument } = useStudio()

  const dataSourceIdentifier = params.dataSourceIdentifier || null
  const dataSource = useDataSource({
    identifier: enabled ? dataSourceIdentifier : null,
    node: nodeAddress,
    additionalData: params.dataSourceAdditionalData,
    disableCaching: params.dataSourceDisableCaching === true,
  })
  const dataSourceOptions = useMemo(
    () =>
      dataSourceSelectOptions(dataSource.data).map((option): NodeSearchHit => ({
        id: option.key,
        label: option.label,
        iconClass: option.icon ? faClassName(option.icon) : null,
        group: option.group,
        disabled: option.disabled,
      })),
    [dataSource.data],
  )
  useEffect(() => {
    if (dataSource.error)
      toast.error(dataSource.error, {
        title: translate(
          'editor.loadingOptionsFailed',
          'Loading options failed',
        ),
      })
  }, [dataSource.error])

  const limit =
    typeof params.limit === 'number' && params.limit > 0
      ? Math.floor(params.limit)
      : DEFAULT_SEARCH_LIMIT
  const search = useDocumentSearch(
    editingSiteNode(
      site,
      workspaceName,
      selectedDocument?.dimensionSpacePoint,
      nodeAddress,
    ),
    searchTerm,
    nodeTypesFilter({ nodeTypes: params.nodeTypes }),
    {
      minLength: 0,
      limit,
      enabled: dataSourceIdentifier === null && enabled,
    },
  )
  useEffect(() => {
    if (search.error)
      toast.error(search.error, {
        title: translate('editor.searchFailed', 'Search failed'),
      })
  }, [search.error])

  if (dataSourceIdentifier !== null) {
    const term = searchTerm.trim().toLowerCase()
    return {
      hits: term
        ? dataSourceOptions.filter((option) =>
            option.label.toLowerCase().includes(term),
          )
        : dataSourceOptions,
      loading: dataSource.isPending,
      hint: null,
      dataSourceOptions,
    }
  }

  return {
    hits: search.hits.map((node): NodeSearchHit => ({
      id: node.nodeAggregateId,
      label: node.label || node.nodeAggregateId,
      iconClass: resolveNodeTypeIconClass(nodeTypes, node.nodeType),
      secondary: documentBreadcrumb(node, nodeTypes).join(' › '),
    })),
    loading: search.loading,
    hint:
      search.more && !search.loading
        ? translate(
            'editor.reference.moreMatches',
            'More entries match — type to narrow the list',
          )
        : null,
    dataSourceOptions: [],
  }
}
