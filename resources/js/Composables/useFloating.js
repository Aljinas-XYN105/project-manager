import { ref, watch, nextTick, onBeforeUnmount } from 'vue'

const GAP = 4
const EDGE = 8

// Positions a teleported dropdown next to its trigger, so cards and modals can't clip it and it stays on screen.
export function useFloating(open, anchor, minWidth = 0) {
    const panel = ref(null)
    const style = ref({ position: 'fixed', visibility: 'hidden' })

    function place() {
        if (!anchor.value || !panel.value) return
        const rect = anchor.value.getBoundingClientRect()
        const screenWidth = document.documentElement.clientWidth
        const screenHeight = window.visualViewport?.height ?? window.innerHeight
        const width = Math.min(Math.max(rect.width, minWidth), screenWidth - EDGE * 2)
        const left = Math.max(EDGE, Math.min(rect.left, screenWidth - width - EDGE))
        const below = screenHeight - rect.bottom - GAP - EDGE
        const above = rect.top - GAP - EDGE
        const flip = below < Math.min(panel.value.scrollHeight, 320) && above > below

        style.value = {
            position: 'fixed',
            left: `${left}px`,
            width: `${width}px`,
            top: flip ? 'auto' : `${rect.bottom + GAP}px`,
            bottom: flip ? `${window.innerHeight - rect.top + GAP}px` : 'auto',
            maxHeight: `${Math.max(160, flip ? above : below)}px`,
            overflowY: 'auto',
            zIndex: 1000,
        }
    }

    function listen(on) {
        const method = on ? 'addEventListener' : 'removeEventListener'
        window[method]('scroll', place, true)
        window[method]('resize', place)
        window.visualViewport?.[method]('resize', place)
    }

    watch(open, async (isOpen) => {
        listen(isOpen)
        style.value = { position: 'fixed', visibility: 'hidden' }
        if (!isOpen) return
        await nextTick()
        place()
    })

    onBeforeUnmount(() => listen(false))

    return { panel, style }
}
