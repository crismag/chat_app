import { expect, test } from 'vitest'
import { crumbsFor } from './Breadcrumbs.tsx'

const labels = (path: string) => crumbsFor(path).map((crumb) => crumb.label)

test('a destination is its own crumb, and is not a link to itself', () => {
  expect(crumbsFor('/')).toEqual([{ label: 'Reflect' }])
  expect(crumbsFor('/notes')).toEqual([{ label: 'Notes' }])
})

test('a page inside a destination leads back to it', () => {
  expect(crumbsFor('/reflections/abc')[0]).toEqual({ label: 'Reflections', to: '/reflections' })
  expect(labels('/messages/t1')).toEqual(['Messages', 'Conversation'])
  expect(labels('/community/c1')).toEqual(['Community', 'Manage'])
  expect(labels('/community/publications/p1')).toEqual(['Community', 'Shared reflection'])
})

test('the last crumb is never a link, whatever the address', () => {
  for (const path of ['/', '/reflections/a', '/messages', '/create', '/profile/ada', '/nope']) {
    expect(crumbsFor(path).at(-1)?.to, path).toBeUndefined()
  }
})
