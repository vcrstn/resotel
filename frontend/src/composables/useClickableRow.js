/**
 * Activates a clickable table row on Enter or Space keydown while ignoring
 * key events originating from nested interactive controls (e.g. Edit buttons).
 *
 * @param {KeyboardEvent} event
 * @param {Function} onActivate
 */
export function onClickableRowKeydown(event, onActivate) {
  if (typeof onActivate !== 'function') return

  if (event.target !== event.currentTarget) {
    const interactiveAncestor = event.target?.closest?.(
      'button, a, input, select, textarea, [role="button"], [role="menuitem"]'
    )
    if (interactiveAncestor && interactiveAncestor !== event.currentTarget) {
      return
    }
  }

  if (event.key === 'Enter' || event.key === ' ') {
    event.preventDefault()
    onActivate()
  }
}
