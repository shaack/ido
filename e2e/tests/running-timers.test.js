import {after, afterEach, before, beforeEach, describe, it} from "node:test"
import assert from "node:assert/strict"
import {IdoBrowser} from "../IdoBrowser.js"

// Anzeige laufender und pausierter Stoppuhren in Taskliste und Dashboard
// (webroot/assets/scripts/running-timers.js).
describe("Running timers in lists", () => {
    const ido = new IdoBrowser()
    let page
    let tracking

    const link = (taskId) => `a[data-timer-task="${taskId}"]`

    before(async () => {
        await ido.launch()
        page = await ido.newPage()
        tracking = await ido.createTracking(page)
    })

    beforeEach(async () => {
        await page.goto(ido.url("/tasks"))
        await ido.clearTimers(page)
        page.errors.length = 0
    })

    afterEach(async () => {
        assert.deepEqual(page.errors, [], "JavaScript errors on the page")
        await ido.clearTimers(page)
    })

    after(async () => {
        await ido.close()
    })

    it("leaves tasks without a timer untouched", async () => {
        await page.goto(ido.url("/tasks"))
        const href = await page.$eval(link(tracking.taskId), (a) => a.getAttribute("href"))
        assert.equal(href, "/timeTrackings/add?task_id=" + tracking.taskId)
        assert.equal(await page.$(link(tracking.taskId) + " .timer-badge"), null)
    })

    for (const path of ["/tasks", "/"]) {
        it("marks a running timer on " + path, async () => {
            await IdoBrowser.setTimerState(page, tracking.trackingId, {
                taskId: tracking.taskId, secondsTillLastPause: 0, runningSince: Date.now() - 12 * 60000
            })
            await page.goto(ido.url(path))
            const result = await page.$eval(link(tracking.taskId), (a) => ({
                running: a.classList.contains("timer-running"),
                href: a.getAttribute("href"),
                badge: a.querySelector(".timer-badge")?.textContent
            }))
            assert.deepEqual(result, {
                running: true, href: "/time-trackings/track/" + tracking.trackingId, badge: "12 min"
            })
        })
    }

    it("marks a paused timer", async () => {
        await IdoBrowser.setTimerState(page, tracking.trackingId, {
            taskId: tracking.taskId, secondsTillLastPause: 300, runningSince: null, additionalMinutes: 5
        })
        await page.goto(ido.url("/tasks"))
        const result = await page.$eval(link(tracking.taskId), (a) => ({
            paused: a.classList.contains("timer-paused"),
            badge: a.querySelector(".timer-badge")?.textContent
        }))
        assert.deepEqual(result, {paused: true, badge: "10 min"})
    })

    it("follows Start and Reset in another tab", async () => {
        await page.goto(ido.url("/tasks"))
        const stopwatchPage = await ido.newPage()
        try {
            await stopwatchPage.goto(ido.url("/time-trackings/track/" + tracking.trackingId))
            await stopwatchPage.waitForFunction(() => window.stopwatch !== undefined)
            await stopwatchPage.click("#btn-start")
            await page.waitForSelector(link(tracking.taskId) + ".timer-running", {timeout: 3000})
            await stopwatchPage.click("#btn-reset")
            await page.waitForFunction((selector) => !document.querySelector(selector),
                {timeout: 3000}, link(tracking.taskId) + " .timer-badge")
            assert.deepEqual(stopwatchPage.errors, [])
        } finally {
            await stopwatchPage.close()
        }
    })
})
