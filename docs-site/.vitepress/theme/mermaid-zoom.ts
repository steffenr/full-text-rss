/**
 * Click-to-enlarge for Mermaid diagrams: a full-screen viewer with wheel zoom, drag to pan and keyboard support.
 * Diagrams render asynchronously, so everything hangs off event delegation and a MutationObserver.
 */

const MIN_SCALE = 0.5
const MAX_SCALE = 8

interface ViewState {
  scale: number
  x: number
  y: number
}

export function installMermaidZoom(): void {
  decorate()
  new MutationObserver(decorate).observe(document.body, { childList: true, subtree: true })

  document.addEventListener('click', (event) => {
    const diagram = (event.target as Element | null)?.closest<HTMLElement>('.mermaid')

    if (diagram?.querySelector('svg') && !document.querySelector('.mz-overlay')) {
      open(diagram)
    }
  })

  document.addEventListener('keydown', (event) => {
    const diagram = (event.target as Element | null)?.closest<HTMLElement>('.mermaid')

    if ((event.key === 'Enter' || event.key === ' ') && diagram?.querySelector('svg')) {
      event.preventDefault()
      open(diagram)
    }
  })
}

function decorate(): void {
  document.querySelectorAll<HTMLElement>('.mermaid').forEach((diagram) => {
    if (diagram.dataset.mzReady || !diagram.querySelector('svg')) {
      return
    }

    diagram.dataset.mzReady = 'true'
    diagram.tabIndex = 0
    diagram.setAttribute('role', 'button')
    diagram.setAttribute('aria-label', 'Diagram. Press Enter to enlarge.')
    diagram.title = 'Click to enlarge'
  })
}

function open(diagram: HTMLElement): void {
  const source = diagram.querySelector('svg')

  if (!source) {
    return
  }

  const opener = document.activeElement as HTMLElement | null
  const overlay = document.createElement('div')
  overlay.className = 'mz-overlay'
  overlay.setAttribute('role', 'dialog')
  overlay.setAttribute('aria-modal', 'true')
  overlay.setAttribute('aria-label', 'Enlarged diagram')

  const stage = document.createElement('div')
  stage.className = 'mz-stage'

  const canvas = document.createElement('div')
  canvas.className = 'mz-canvas'

  const svg = source.cloneNode(true) as SVGSVGElement
  svg.removeAttribute('width')
  svg.removeAttribute('height')
  svg.style.maxWidth = 'none'
  svg.style.width = '100%'
  svg.style.height = '100%'
  canvas.append(svg)
  stage.append(canvas)

  const toolbar = document.createElement('div')
  toolbar.className = 'mz-toolbar'

  const state: ViewState = { scale: 1, x: 0, y: 0 }
  const paint = (): void => {
    canvas.style.transform = `translate(${state.x}px, ${state.y}px) scale(${state.scale})`
  }
  const zoomBy = (factor: number, originX = 0, originY = 0): void => {
    const next = Math.min(MAX_SCALE, Math.max(MIN_SCALE, state.scale * factor))
    const ratio = next / state.scale
    state.x = originX - (originX - state.x) * ratio
    state.y = originY - (originY - state.y) * ratio
    state.scale = next
    paint()
  }
  const reset = (): void => {
    state.scale = 1
    state.x = 0
    state.y = 0
    paint()
  }
  const close = (): void => {
    document.removeEventListener('keydown', onKey, true)
    overlay.remove()
    document.body.classList.remove('mz-open')
    opener?.focus()
  }
  const button = (label: string, text: string, action: () => void): HTMLButtonElement => {
    const el = document.createElement('button')
    el.type = 'button'
    el.textContent = text
    el.setAttribute('aria-label', label)
    el.title = label
    el.addEventListener('click', (event) => {
      event.stopPropagation()
      action()
    })
    return el
  }

  toolbar.append(
    button('Zoom in', '+', () => zoomBy(1.4)),
    button('Zoom out', '−', () => zoomBy(1 / 1.4)),
    button('Reset view', 'Reset', reset),
    button('Close (Esc)', '✕', close),
  )

  const onKey = (event: KeyboardEvent): void => {
    if (event.key === 'Escape') {
      event.stopPropagation()
      close()
    } else if (event.key === '+' || event.key === '=') {
      zoomBy(1.4)
    } else if (event.key === '-') {
      zoomBy(1 / 1.4)
    } else if (event.key === '0') {
      reset()
    }
  }

  // Zoom around the pointer, relative to the centre of the stage.
  stage.addEventListener(
    'wheel',
    (event) => {
      event.preventDefault()
      const box = stage.getBoundingClientRect()
      zoomBy(event.deltaY < 0 ? 1.15 : 1 / 1.15, event.clientX - box.left - box.width / 2, event.clientY - box.top - box.height / 2)
    },
    { passive: false },
  )

  let drag: { startX: number; startY: number; originX: number; originY: number } | null = null
  stage.addEventListener('pointerdown', (event) => {
    drag = { startX: event.clientX, startY: event.clientY, originX: state.x, originY: state.y }
    stage.setPointerCapture(event.pointerId)
    stage.classList.add('mz-dragging')
  })
  stage.addEventListener('pointermove', (event) => {
    if (drag) {
      state.x = drag.originX + event.clientX - drag.startX
      state.y = drag.originY + event.clientY - drag.startY
      paint()
    }
  })
  const endDrag = (): void => {
    drag = null
    stage.classList.remove('mz-dragging')
  }
  stage.addEventListener('pointerup', endDrag)
  stage.addEventListener('pointercancel', endDrag)
  stage.addEventListener('dblclick', reset)

  // A click on the empty backdrop closes the viewer; a click that ended a drag does not.
  overlay.addEventListener('click', (event) => {
    if (event.target === overlay || event.target === stage) {
      close()
    }
  })

  const hint = document.createElement('p')
  hint.className = 'mz-hint'
  hint.textContent = 'Scroll to zoom, drag to move, double-click to reset, Esc to close'

  overlay.append(stage, toolbar, hint)
  document.body.append(overlay)
  document.body.classList.add('mz-open')
  document.addEventListener('keydown', onKey, true)
  toolbar.querySelector('button')?.focus()
}
