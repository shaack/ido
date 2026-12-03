import puppeteer from "puppeteer"

/**
 * Browser für die E2E-Tests. Läuft gegen die lokale Instanz aus compose/
 * (./run.sh), Basis-URL über IDO_URL änderbar.
 *
 * Jede Seite sammelt ihre JavaScript-Fehler in page.errors. Ein Syntaxfehler
 * im Inline-Skript der Stoppuhr hat die Seite einmal stumm lahmgelegt, die
 * Tests prüfen deshalb immer auch, dass keine Fehler auftreten.
 */
export class IdoBrowser {

    #browser = null

    constructor(baseUrl = process.env.IDO_URL || "http://localhost:21001") {
        this.baseUrl = baseUrl.replace(/\/$/, "")
    }

    async launch() {
        this.#browser = await puppeteer.launch({
            headless: process.env.HEADLESS !== "false",
            args: ["--lang=de-DE"]
        })
        return this
    }

    async close() {
        await this.#browser?.close()
    }

    url(path) {
        return this.baseUrl + path
    }

    async newPage() {
        const page = await this.#browser.newPage()
        // Desktop-Breite. Bei Puppeteers Vorgabe von 800 x 600 liegt die
        // untere Tab-Leiste über dem Speichern-Knopf, Klicks landen dann auf
        // "Tasks".
        await page.setViewport({width: 1280, height: 1000})
        page.errors = []
        page.on("pageerror", (error) => page.errors.push(error.message))
        page.on("console", (message) => {
            if (message.type() === "error") {
                page.errors.push(message.text())
            }
        })
        // Die Warnung beim Verlassen mit ungespeicherter Zeit bestätigen.
        page.on("dialog", (dialog) => dialog.accept())
        return page
    }

    /**
     * Legt über /timeTrackings/add eine leere Erfassung am ersten Task der
     * Taskliste an, wie der Stoppuhr-Link es tut. Leere Erfassungen räumt die
     * App nach drei Tagen selbst weg. Liefert {trackingId, taskId}.
     */
    async createTracking(page) {
        await page.goto(this.url("/tasks"))
        const taskId = await page.$eval('a[href*="/timeTrackings/add?task_id="]',
            (link) => link.dataset.timerTask || new URL(link.href).searchParams.get("task_id"))
        await page.goto(this.url("/timeTrackings/add?task_id=" + taskId))
        const match = page.url().match(/\/track\/(\d+)/)
        if (!match) {
            throw new Error("No tracking created, landed on " + page.url())
        }
        return {trackingId: Number(match[1]), taskId: Number(taskId)}
    }

    /** Entfernt alle Stoppuhr-Stände aus dem localStorage der Seite. */
    async clearTimers(page) {
        await page.evaluate(() => {
            for (const key of Object.keys(localStorage)) {
                if (key.startsWith("ido.stopwatch.")) {
                    localStorage.removeItem(key)
                }
            }
        })
    }

    static async timerState(page, trackingId) {
        return page.evaluate((key) => JSON.parse(localStorage.getItem(key)), "ido.stopwatch." + trackingId)
    }

    static async setTimerState(page, trackingId, state) {
        await page.evaluate((key, value) => localStorage.setItem(key, JSON.stringify(value)),
            "ido.stopwatch." + trackingId, {savedAt: Date.now(), additionalMinutes: 0, ...state})
    }

    static async minutesShown(page) {
        return parseFloat(await page.$eval("#stopwatch", (input) => input.value))
    }

    static async running(page) {
        return page.evaluate(() => window.stopwatch.running())
    }
}
