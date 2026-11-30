/// <reference types="node" />
import assert from 'node:assert/strict'
import { describe, it } from 'node:test'

import { documentIdPath } from './rules.ts'

const isDocument = (nodeType: string) => nodeType === 'Vendor:Page'

void describe('documentIdPath', () => {
  void it('keeps a chain of documents as it is', () => {
    assert.deepEqual(
      documentIdPath(
        [
          { nodeAggregateId: 'sub-page', nodeType: 'Vendor:Page' },
          { nodeAggregateId: 'page', nodeType: 'Vendor:Page' },
          { nodeAggregateId: 'site', nodeType: 'Vendor:Page' },
        ],
        isDocument,
      ),
      ['sub-page', 'page', 'site'],
    )
  })

  void it('starts the chain of a content element at the page it sits on', () => {
    assert.deepEqual(
      documentIdPath(
        [
          { nodeAggregateId: 'text', nodeType: 'Vendor:Text' },
          { nodeAggregateId: 'section', nodeType: 'Vendor:Section' },
          { nodeAggregateId: 'main', nodeType: 'Neos.Neos:ContentCollection' },
          { nodeAggregateId: 'page', nodeType: 'Vendor:Page' },
          { nodeAggregateId: 'site', nodeType: 'Vendor:Page' },
        ],
        isDocument,
      ),
      ['page', 'site'],
    )
  })

  void it('keeps a link whose type was never observed', () => {
    assert.deepEqual(
      documentIdPath(
        [
          { nodeAggregateId: 'text', nodeType: 'Vendor:Text' },
          { nodeAggregateId: 'page', nodeType: 'Vendor:Page' },
          { nodeAggregateId: 'site' },
        ],
        isDocument,
      ),
      ['page', 'site'],
    )
  })
})
