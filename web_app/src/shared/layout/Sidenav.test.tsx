import { afterEach, expect, test, vi } from 'vitest'
import { cleanup, render, screen, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router'

import { App } from '../../app/App.tsx'
import { DOCKED_QUERY } from '../ui/useMediaQuery.ts'

/** A window wide enough to dock, and a visitor with nothing but messages waiting. */
function renderDocked(path: string, waiting = 0) {
  vi.stubGlobal('matchMedia', (query: string) => ({
    matches: query === DOCKED_QUERY,
    media: query,
    addEventListener: () => {},
    removeEventListener: () => {},
  }))
  vi.stubGlobal(
    'fetch',
    vi.fn(async (input: RequestInfo | URL) =>
      String(input).includes('/messaging/waiting')
        ? Response.json({ messages: waiting, requests: 0, total: waiting })
        : Response.json({ error: { message: 'No session' } }, { status: 401 }),
    ),
  )
  return render(
    <MemoryRouter initialEntries={[path]}>
      <App />
    </MemoryRouter>,
  )
}

afterEach(() => {
  cleanup()
  vi.unstubAllGlobals()
})

test('docked, the destinations are in the panel and nowhere else on a desktop', async () => {
  renderDocked('/nope')
  const navs = await screen.findAllByRole('navigation', { name: 'Primary desktop' })
  expect(navs).toHaveLength(1)
  const links = within(navs[0]!).getAllByRole('link').map((link) => link.textContent)
  expect(links).toEqual(['Reflect', 'Reflections', 'Notes', 'Messages', 'Community'])
  expect(screen.getByRole('navigation', { name: 'Breadcrumb' })).toBeInTheDocument()
})

test('the narrow panel on Reflect keeps every name', async () => {
  window.localStorage.setItem('chat.intro.seen', 'seen')
  renderDocked('/')
  const nav = await screen.findByRole('navigation', { name: 'Primary desktop' })
  expect(nav.closest('[data-mini]')).toHaveAttribute('data-mini', 'true')
  for (const name of ['Reflect', 'Reflections', 'Notes', 'Messages', 'Community']) {
    expect(within(nav).getByRole('link', { name })).toHaveAttribute('title', name)
  }
})

test('waiting messages are counted in the panel, and said aloud', async () => {
  renderDocked('/nope', 3)
  const nav = await screen.findByRole('navigation', { name: 'Primary desktop' })
  expect(await within(nav).findByRole('link', { name: /Messages.*3/ })).toBeInTheDocument()
})
