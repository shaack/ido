import {after, afterEach, before, beforeEach, describe, it} from "node:test"
import assert from "node:assert/strict"
import {setTimeout as sleep} from "node:timers/promises"
import {IdoBrowser} from "../IdoBrowser.js"

// Die Stoppuhr auf /time-trackings/track/<id>.
describe("Stopwatch", () => {
    const ido = new IdoBrowser()
    let page
    let tracking

    const open = async () => {
        await page.goto(ido.url("/time-trackings/track/" + tracking.trackingId))
        await page.waitForFunction(() => window.stopwatch !== undefined)
    }

    before(async () => {
        await ido.launch()
        page = await ido.newPage()
        tracking = await ido.createTracking(page)
    })

    beforeEach(async () => {
        await open()
        await ido.clearTimers(page)
        await open()
        page.errors.length = 0
    })

    afterEach(async () => {
        assert.deepEqual(page.errors, [], "JavaScript errors on the page")
        await ido.clearTimers(page)
    })

    after(async () => {
        await ido.close()
    })

    it("loads without errors and shows zero", async () => {
        assert.equal(await page.$eval("#stopwatch", (input) => input.value), "0.00")
        assert.equal(await IdoBrowser.running(page), false)
    })

    it("runs after Start", async () => {
        await page.click("#btn-start")
        assert.equal(await IdoBrowser.running(page), true)
        await sleep(1500)
        assert.ok(await IdoBrowser.minutesShown(page) > 0, "time advances")
        const state = await IdoBrowser.timerState(page, tracking.trackingId)
        assert.ok(state.runningSince > 0, "running state is stored")
        assert.equal(state.taskId, tracking.taskId)
    })

    it("holds the time on Pause and stores it", async () => {
        await page.click("#btn-start")
        await sleep(1500)
        await page.click("#btn-pause")
        const shown = await IdoBrowser.minutesShown(page)
        await sleep(1500)
        assert.equal(await IdoBrowser.minutesShown(page), shown)
        assert.equal(await IdoBrowser.running(page), false)
        const state = await IdoBrowser.timerState(page, tracking.trackingId)
        assert.equal(state.runningSince, null)
        assert.ok(state.secondsTillLastPause > 1)
    })

    it("adds and removes five minutes", async () => {
        await page.click("#btn-plus")
        await page.click("#btn-plus")
        assert.equal(await IdoBrowser.minutesShown(page), 10)
        await page.click("#btn-minus")
        assert.equal(await IdoBrowser.minutesShown(page), 5)
        assert.equal((await IdoBrowser.timerState(page, tracking.trackingId)).additionalMinutes, 5)
    })

    it("keeps running across a reload, including the time in between", async () => {
        await IdoBrowser.setTimerState(page, tracking.trackingId, {
            taskId: tracking.taskId, secondsTillLastPause: 120, runningSince: Date.now() - 10 * 60000, additionalMinutes: 5
        })
        await open()
        assert.equal(await IdoBrowser.running(page), true)
        const minutes = await IdoBrowser.minutesShown(page)
        assert.ok(minutes >= 17 && minutes < 17.1, "2 + 10 + 5 minutes, got " + minutes)
    })

    it("restores a paused stopwatch as paused", async () => {
        await IdoBrowser.setTimerState(page, tracking.trackingId, {
            taskId: tracking.taskId, secondsTillLastPause: 600, runningSince: null
        })
        await open()
        assert.equal(await IdoBrowser.running(page), false)
        assert.equal(await IdoBrowser.minutesShown(page), 10)
    })

    it("clears everything on Reset", async () => {
        await page.click("#btn-plus")
        await page.click("#btn-start")
        await page.click("#btn-reset")
        assert.equal(await IdoBrowser.minutesShown(page), 0)
        assert.equal(await IdoBrowser.timerState(page, tracking.trackingId), null)
    })

    it("saves the stopwatch time rounded up to the quarter hour", async () => {
        // Die Anfrage wird abgefangen und nicht gesendet, die Datenbank bleibt
        // unberührt.
        await page.$eval("#duration", (input) => input.value = "0.5")
        await page.click("#btn-plus")
        await page.click("#btn-plus")
        await page.click("#btn-plus")
        await page.click("#btn-plus")
        await page.setRequestInterception(true)
        let posted = null
        const onRequest = (request) => {
            if (request.method() === "POST") {
                posted = new URLSearchParams(request.postData())
                request.abort()
            } else {
                request.continue()
            }
        }
        page.on("request", onRequest)
        try {
            const stored = await IdoBrowser.timerState(page, tracking.trackingId)
            assert.equal(stored.additionalMinutes, 20)
            await page.click("#time-tracking-form button.btn-primary")
            await sleep(500)
        } finally {
            page.off("request", onRequest)
            await page.setRequestInterception(false)
        }
        assert.ok(posted, "the form was submitted")
        // 0,5 h plus 20 Minuten sind 0,83 h, aufgerundet 1,00 h.
        assert.equal(posted.get("duration"), "1.00")
        await page.goto(ido.url("/tasks"))
        assert.equal(await IdoBrowser.timerState(page, tracking.trackingId), null, "state is cleared after saving")
    })
})
