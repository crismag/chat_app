import { Link, useLocation } from 'react-router'
import styles from './Breadcrumbs.module.css'

type Crumb = { label: string; to?: string }

/*
 * Where this screen sits, for the bar above a docked page.
 *
 * Read from the address rather than handed up by each page: the names are the
 * navigation's own, and a page that forgot to describe itself would leave the
 * bar blank. What an individual reflection is called is the page's heading, so
 * the last crumb says what kind of thing is open and does not repeat it.
 */
export function crumbsFor(pathname: string): Crumb[] {
  const [first, second] = pathname.split('/').filter(Boolean)
  switch (first) {
    case undefined:
      return [{ label: 'Reflect' }]
    case 'reflections':
      return second
        ? [{ label: 'Reflections', to: '/reflections' }, { label: 'Reading' }]
        : [{ label: 'Reflections' }]
    case 'notes':
      return [{ label: 'Notes' }]
    case 'messages':
      return second
        ? [{ label: 'Messages', to: '/messages' }, { label: 'Conversation' }]
        : [{ label: 'Messages' }]
    case 'community':
      if (!second) return [{ label: 'Community' }]
      return [
        { label: 'Community', to: '/community' },
        { label: second === 'publications' ? 'Shared reflection' : 'Manage' },
      ]
    case 'create':
      return [{ label: 'Reflections', to: '/reflections' }, { label: 'Create an image' }]
    case 'profile':
      return [{ label: 'Profile' }]
    default:
      return [{ label: 'Not found' }]
  }
}

export function Breadcrumbs() {
  const { pathname } = useLocation()
  return (
    <nav aria-label="Breadcrumb">
      <ol className={styles.crumbs}>
        {crumbsFor(pathname).map(({ label, to }) => (
          <li key={label}>
            {to ? <Link to={to}>{label}</Link> : <span aria-current="page">{label}</span>}
          </li>
        ))}
      </ol>
    </nav>
  )
}
