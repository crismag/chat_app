import { NavLink } from 'react-router'
import type { ComponentType } from 'react'
import { badgeLabel, badgeText, type Waiting } from '../../messaging/useWaiting.ts'
import { Wordmark } from './Wordmark.tsx'
import styles from './Sidenav.module.css'

export type Destination = {
  to: string
  label: string
  end: boolean
  Icon: ComponentType<{ className?: string }>
}

/*
 * The docked navigation, from Material Dashboard PRO's Sidenav.
 *
 * It takes over from the header's row of links once the window has room for a
 * panel, and is never on screen with them: the shell renders one or the other,
 * so a screen reader meets a single "Primary desktop" navigation at any width.
 *
 * `mini` is the 80px form. Reflect uses it, because that page is three columns
 * of its own and 142 more pixels of navigation would come out of the writing.
 * The words go and the names do not: each link keeps its label for a screen
 * reader and as a tooltip.
 */
export function Sidenav({
  destinations,
  mini,
  waiting,
}: {
  destinations: readonly Destination[]
  mini: boolean
  waiting: Waiting
}) {
  return (
    <aside className={styles.sidenav} data-mini={mini ? 'true' : 'false'}>
      <NavLink to="/" className={styles.brand} title={mini ? 'C.H.A.T.' : undefined}>
        <Wordmark className={styles.wordmark} />
        {mini ? null : (
          <span className={styles.tagline}>Content · Heart · Application · Testimony</span>
        )}
      </NavLink>

      <hr className={styles.rule} />

      <nav className={styles.nav} aria-label="Primary desktop">
        {destinations.map(({ to, label, end, Icon }) => {
          const count = to === '/messages' ? waiting.total : 0
          return (
            <NavLink
              key={to}
              to={to}
              end={end}
              title={mini ? label : undefined}
              className={({ isActive }) =>
                isActive ? `${styles.item} ${styles.active}` : styles.item
              }
            >
              <Icon className={styles.icon} />
              <span className={mini ? 'sr-only' : undefined}>{label}</span>
              {count > 0 ? (
                <>
                  <span className={styles.count} aria-hidden="true">
                    {badgeText(count)}
                  </span>
                  <span className="sr-only">, {badgeLabel(waiting)}</span>
                </>
              ) : null}
            </NavLink>
          )
        })}
      </nav>
    </aside>
  )
}
