import styles from './Wordmark.module.css'

/*
 * The four letters, in the colour each section carries wherever it appears.
 *
 * The framework is the product, so it is on screen rather than in the docs.
 * Shared by the header and the docked navigation, which are never shown
 * together but must not drift apart.
 */
const letters = [
  { letter: 'C', word: 'Content', className: styles.content },
  { letter: 'H', word: 'Heart', className: styles.heart },
  { letter: 'A', word: 'Application', className: styles.application },
  { letter: 'T', word: 'Testimony', className: styles.testimony },
] as const

export function Wordmark({ className }: { className?: string }) {
  return (
    <span className={className ? `${styles.wordmark} ${className}` : styles.wordmark}>
      {letters.map(({ letter, word, className: tone }) => (
        <span key={letter} className={tone} title={word}>
          {letter}
          <span aria-hidden="true">.</span>
        </span>
      ))}
    </span>
  )
}
