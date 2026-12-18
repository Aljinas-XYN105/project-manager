import { ref, watch, onMounted, onUnmounted } from 'vue'

const IDLE_MS = 2 * 60 * 60 * 1000
const WARNING_MS = 10 * 60 * 1000
const OVERTIME_GRACE_MINS = 30
const ACTIVITY_PING_MS = 60 * 1000
export const ACTIVITY_KEY = 'last_activity_at'
const OT_DEADLINE_KEY = 'ot_deadline'
const OT_SNOOZE_KEY = 'ot_snooze_until'
const EVENTS = ['mousemove', 'mousedown', 'keydown', 'touchstart', 'scroll', 'wheel']

// Timestamps live in localStorage so they survive navigation, app suspension and are shared between tabs.
const read = (key) => { try { return Number(localStorage.getItem(key)) || 0 } catch { return 0 } }
const write = (key, value) => {
    try { value ? localStorage.setItem(key, String(value)) : localStorage.removeItem(key) } catch {}
}

export function useAutoClockOut({ clockedIn, workedMinutes, dayMinutes, onClockedOut, alert }) {
    const idleOpen = ref(false)
    const overtimeOpen = ref(false)
    const noticeOpen = ref(false)
    const secondsLeft = ref(0)
    let lastActivity = read(ACTIVITY_KEY) || Date.now()
    let lastPing = 0
    let busy = false
    let ticker = null

    function markActive() {
        // While the popup is up only its buttons count, otherwise a stray touch closes it.
        if (idleOpen.value) return
        const now = Date.now()
        if (now - lastActivity >= IDLE_MS && clockedIn.value) return tick()
        lastActivity = now
        write(ACTIVITY_KEY, now)
        if (clockedIn.value && now - lastPing >= ACTIVITY_PING_MS) {
            lastPing = now
            window.axios.post('/attendance/activity').catch(() => {})
        }
    }

    function stillHere() {
        idleOpen.value = false
        markActive()
    }

    function stillWorking() {
        overtimeOpen.value = false
        write(OT_DEADLINE_KEY, 0)
        write(OT_SNOOZE_KEY, Date.now() + IDLE_MS)
        stillHere()
    }

    // endedAt is when the countdown ran out, which is earlier than now if the app was closed or asleep.
    async function autoClockOut(reason, endedAt = Date.now()) {
        if (busy) return
        busy = true
        idleOpen.value = overtimeOpen.value = false
        write(OT_DEADLINE_KEY, 0)
        try {
            const { data } = await window.axios.post('/attendance/idle-clock-out', { reason, ended_at: Math.round(endedAt / 1000) })
            if (data.skipped) {
                lastActivity = Date.now()
                write(ACTIVITY_KEY, lastActivity)
            } else {
                onClockedOut(data)
                noticeOpen.value = true
            }
        } catch {
            // Still clocked in; the next tick retries.
        } finally {
            busy = false
        }
    }

    function tick() {
        if (!clockedIn.value) {
            idleOpen.value = overtimeOpen.value = false
            write(OT_DEADLINE_KEY, 0)
            return
        }
        const now = Date.now()
        lastActivity = Math.max(lastActivity, read(ACTIVITY_KEY))

        if (now - lastActivity >= IDLE_MS) {
            const left = lastActivity + IDLE_MS + WARNING_MS - now
            if (left <= 0) return autoClockOut('idle', now + left)
            if (!idleOpen.value) alert()
            idleOpen.value = true
            overtimeOpen.value = false
            secondsLeft.value = Math.ceil(left / 1000)
            return
        }
        idleOpen.value = false

        let deadline = read(OT_DEADLINE_KEY)
        if (!deadline) {
            if (workedMinutes() < dayMinutes() + OVERTIME_GRACE_MINS || now < read(OT_SNOOZE_KEY)) return
            deadline = now + WARNING_MS
            write(OT_DEADLINE_KEY, deadline)
            alert()
        }
        if (deadline <= now) return autoClockOut('overtime', deadline)
        overtimeOpen.value = true
        secondsLeft.value = Math.ceil((deadline - now) / 1000)
    }

    watch(clockedIn, (value) => {
        if (!value) return
        noticeOpen.value = false
        lastActivity = Date.now()
        write(ACTIVITY_KEY, lastActivity)
    })

    const onVisible = () => { if (!document.hidden) tick() }

    onMounted(() => {
        // Check before recording anything, so reopening a suspended app still shows the popup.
        tick()
        EVENTS.forEach((e) => document.addEventListener(e, markActive, { passive: true, capture: true }))
        document.addEventListener('visibilitychange', onVisible)
        ticker = setInterval(tick, 1000)
    })

    onUnmounted(() => {
        EVENTS.forEach((e) => document.removeEventListener(e, markActive, { capture: true }))
        document.removeEventListener('visibilitychange', onVisible)
        clearInterval(ticker)
    })

    return { idleOpen, overtimeOpen, noticeOpen, secondsLeft, stillHere, stillWorking, autoClockOut }
}
