/**
 * Zeigt in Taskliste und Dashboard, an welchem Task eine Stoppuhr läuft oder
 * pausiert mit ungespeicherter Zeit steht. Die Stoppuhr (TimeTrackings/track)
 * legt ihren Stand im localStorage unter "ido.stopwatch.<Erfassungs-ID>" ab,
 * samt taskId. Hier werden die Stoppuhr-Links /timeTrackings/add?task_id=…
 * markiert und auf die bestehende Erfassung umgebogen. Ohne das legte ein
 * Klick eine neue Erfassung an, und am selben Task liefen zwei Uhren.
 *
 * Reagiert auf das storage-Ereignis, also auch auf Start und Pause in einem
 * anderen Tab, und aktualisiert die Minuten alle 30 Sekunden.
 */
const prefix = "ido.stopwatch."

function readTimers() {
    const timers = new Map()
    try {
        for (let i = 0; i < localStorage.length; i++) {
            const key = localStorage.key(i)
            if (!key || !key.startsWith(prefix)) {
                continue
            }
            const state = JSON.parse(localStorage.getItem(key))
            if (!state || !state.taskId) {
                continue
            }
            const running = !!state.runningSince
            const seconds = (Number(state.secondsTillLastPause) || 0) +
                (running ? Math.max(0, Date.now() - state.runningSince) / 1000 : 0)
            const minutes = seconds / 60 + (Number(state.additionalMinutes) || 0)
            const timer = {trackingId: key.substring(prefix.length), running, minutes}
            // Mehrere Erfassungen am selben Task: die laufende gewinnt.
            const known = timers.get(String(state.taskId))
            if (!known || (running && !known.running)) {
                timers.set(String(state.taskId), timer)
            }
        }
    } catch (e) {
        console.warn(e)
    }
    return timers
}

function render() {
    const timers = readTimers()
    for (const link of document.querySelectorAll('a[href*="/timeTrackings/add?task_id="], a[data-timer-task]')) {
        if (!link.dataset.timerTask) {
            link.dataset.timerTask = new URL(link.href).searchParams.get("task_id")
            link.dataset.timerHref = link.getAttribute("href")
        }
        const timer = timers.get(link.dataset.timerTask)
        let badge = link.querySelector(".timer-badge")
        if (!timer) {
            link.classList.remove("timer-running", "timer-paused")
            link.setAttribute("href", link.dataset.timerHref)
            link.removeAttribute("title")
            badge?.remove()
            continue
        }
        link.classList.toggle("timer-running", timer.running)
        link.classList.toggle("timer-paused", !timer.running)
        link.setAttribute("href", "/time-trackings/track/" + timer.trackingId)
        const minutes = Math.floor(timer.minutes)
        link.title = (timer.running ? "Stopwatch running: " : "Stopwatch paused: ") + minutes + " min"
        if (!badge) {
            badge = document.createElement("span")
            badge.className = "timer-badge"
            link.prepend(badge)
        }
        badge.textContent = minutes + " min"
    }
}

render()
window.addEventListener("storage", (event) => {
    if (!event.key || event.key.startsWith(prefix)) {
        render()
    }
})
// Zurück per Verlauf zeigt die Seite aus dem Cache, der Stand kann alt sein.
window.addEventListener("pageshow", render)
setInterval(render, 30000)
