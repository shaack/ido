<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\TimeTracking $timeTracking
 * @var double $doneToday
 * @var double $doneTask
 */

$this->assign('title', $this->Text->truncate($timeTracking->task->smartName, 20));
$customer = $timeTracking->task->service->project->customer;
$project = $timeTracking->task->service->project;
?>
<header class="page-head">
    <div>
        <p class="track-context">
            <?= $this->element('customer_tag', ['customer' => $customer]) ?>
            <?= h($project->name) ?>
        </p>
        <h1 class="page-title"><?= $timeTracking->task->name ? h($timeTracking->task->name) : '<i>' . h($timeTracking->task->smartName) . '</i>' ?></h1>
    </div>
</header>
<div class="timeTrackings form content track">
    <?= $this->Form->create($timeTracking, ["id" => "time-tracking-form"]) ?>
    <fieldset>
        <div class="stopwatch">
            <label class="stopwatch-display" for="stopwatch">
                <input id="stopwatch" type="text" name="stopwatch" value="0" inputmode="decimal" autocomplete="off"/>
                <span><?= __('minutes') ?></span>
            </label>
            <div class="stopwatch-buttons">
                <button type="button" id="btn-start" class="btn btn-success btn-lg"><?= __('Start') ?></button>
                <button type="button" class="btn btn-outline-warning btn-lg btn-pause" id="btn-pause"><?= __('Pause') ?></button>
                <button type="button" class="btn btn-outline-secondary btn-modify" id="btn-minus" aria-label="<?= __('5 minutes less') ?>">−5</button>
                <button type="button" class="btn btn-outline-secondary btn-modify" id="btn-plus" aria-label="<?= __('5 minutes more') ?>">+5</button>
                <button type="button" class="btn btn-link btn-reset" id="btn-reset"><?= __('Reset') ?></button>
            </div>
            <div class="progress" role="presentation" title="<?= __('Fills every 30 minutes') ?>">
                <div id="progress-bar" class="progress-bar bg-secondary" style=""></div>
            </div>
        </div>
        <div class="track-booking">
            <div class="track-duration"><?= $this->Form->control('duration', ['label' => __('Booked on this entry, hours')]) ?></div>
            <dl class="track-figures">
                <div><dt><?= __('Today') ?></dt><dd><?= $this->Effort->hours((float)$doneToday) ?> h</dd></div>
                <div><dt><?= __('This task') ?></dt><dd><?= $this->Effort->hours((float)$doneTask) ?> h</dd></div>
            </dl>
        </div>
    </fieldset>
    <button class="btn btn-primary btn-lg" onclick="window.stopAndAdd(); return false;">
        <?= __('Add stopwatch time and save') ?>
    </button>
    <?= $this->Form->end() ?>
</div>
<script type="module">
    import {Stopwatch} from "cm-web-modules/src/stopwatch/Stopwatch.js";
    import {Notifications} from "cm-web-modules/src/notifications/Notifications.js";

    const stopwatchOutput = document.getElementById("stopwatch")
    const durationInput = document.getElementById("duration")
    const form = document.getElementById("time-tracking-form")
    // Alle 30 Minuten eine Benachrichtigung, wie lange die Erfassung schon
    // läuft. Vorher gab es genau zwei, bei 25 und bei 60 Minuten, danach nie
    // wieder. Wer eine Erfassung vergaß, wurde also nicht mehr erinnert.
    const notifyEveryMinutes = 30
    let nextNotificationAt = notifyEveryMinutes
    const notifications = new Notifications()
    const progressBar = document.getElementById("progress-bar")
    const title = document.title
    let additionalMinutes = 0

    // Zuletzt geschriebene Werte. Jeder Schreibzugriff auf Titel, Feld oder
    // Balken kostet Layout und Zeichnen, also nur schreiben, was sich ändert.
    let shownMinutes = null
    let shownWidth = null

    // Der Stand der Stoppuhr liegt im localStorage, damit ein Neuladen, ein
    // geschlossener Tab oder ein Browser-Absturz die Zeit nicht verliert.
    // Gespeichert wird kein Zählerstand, sondern der Zeitpunkt des letzten
    // Starts. Die Zeit läuft also auch weiter, während die Seite gar nicht
    // offen ist, genau wie bei einer echten Stoppuhr. Ein Eintrag je Erfassung.
    const storageKey = "ido.stopwatch.<?= (int)$timeTracking->id ?>"
    // Für die Anzeige laufender Uhren in Taskliste und Dashboard
    // (assets/scripts/running-timers.js).
    const taskId = <?= (int)$timeTracking->task_id ?>;
    const storagePrefix = "ido.stopwatch."
    const storageMaxAgeDays = 30

    function saveState() {
        const secondsTillLastPause = stopwatch.secondsExpiredTillLastPause
        const runningSince = stopwatch.running() ? stopwatch.dateAtLatestStart.getTime() : null
        if (runningSince === null && secondsTillLastPause === 0 && additionalMinutes === 0) {
            clearState()
            return
        }
        try {
            localStorage.setItem(storageKey, JSON.stringify({
                taskId, secondsTillLastPause, runningSince, additionalMinutes, savedAt: Date.now()
            }))
        } catch (e) {
            console.warn("Stopwatch state not saved", e)
        }
    }

    function clearState() {
        try {
            localStorage.removeItem(storageKey)
        } catch (e) {
            console.warn(e)
        }
    }

    function restoreState() {
        let state = null
        try {
            state = JSON.parse(localStorage.getItem(storageKey))
        } catch (e) {
            console.warn("Stopwatch state unreadable", e)
        }
        if (!state) {
            return
        }
        additionalMinutes = Number(state.additionalMinutes) || 0
        stopwatch.secondsExpiredTillLastPause = Number(state.secondsTillLastPause) || 0
        const runningSince = Number(state.runningSince) || null
        // Keine Meldung für Schwellen, die schon vor dem Neuladen erreicht waren.
        // Vor dem Start rechnen, start() ruft updateTimerOutput schon auf.
        const runningMinutes = runningSince ? Math.max(0, Date.now() - runningSince) / 60000 : 0
        const minutes = stopwatch.secondsExpiredTillLastPause / 60 + runningMinutes + additionalMinutes
        while (minutes >= nextNotificationAt) {
            nextNotificationAt += notifyEveryMinutes
        }
        if (runningSince) {
            window.clearIdleAlert()
            stopwatch.start()
            // start() setzt den Startzeitpunkt auf jetzt, hier gilt der alte.
            stopwatch.dateAtLatestStart = new Date(runningSince)
            stopwatch.tick()
        }
        // Ältere Einträge ohne taskId nachziehen.
        saveState()
    }

    // Einträge zu Erfassungen, die nie gespeichert wurden, nicht ewig liegen
    // lassen. Ein noch laufender Eintrag bleibt, egal wie alt.
    function pruneStaleStates() {
        try {
            const limit = Date.now() - storageMaxAgeDays * 24 * 60 * 60 * 1000
            for (let i = localStorage.length - 1; i >= 0; i--) {
                const key = localStorage.key(i)
                if (!key || !key.startsWith(storagePrefix) || key === storageKey) {
                    continue
                }
                const state = JSON.parse(localStorage.getItem(key))
                if (!state || (!state.runningSince && state.savedAt < limit)) {
                    localStorage.removeItem(key)
                }
            }
        } catch (e) {
            console.warn(e)
        }
    }

    function updateTimerOutput() {
        const minutesExpired = stopwatch.secondsExpired() / 60 + additionalMinutes
        const minutesText = (Math.round(minutesExpired * 100) / 100).toFixed(2)
        if (minutesText !== shownMinutes) {
            shownMinutes = minutesText
            document.title = title + " ⏱️ " + minutesText
            stopwatchOutput.value = minutesText
        }

        // Nur wenn die Uhr läuft. Sonst meldete auch der +5-Knopf eine "laufende"
        // Erfassung, sobald man sich damit über eine Schwelle hochklickt.
        //
        // while, nicht if: Ein schlafender Tab kann mehrere Schwellen auf einmal
        // überspringen. Gemeldet wird dann nur die zuletzt erreichte, statt eine
        // Flut nachzuschieben.
        if (stopwatch.running() && minutesExpired >= nextNotificationAt) {
            while (minutesExpired >= nextNotificationAt) {
                nextNotificationAt += notifyEveryMinutes
            }
            const reached = nextNotificationAt - notifyEveryMinutes
            notifications.show(
                "Running for " + reached + " minutes",
                "<?= h($timeTracking->task->name) ?>"
            )
        }

        // Der Balken füllt sich innerhalb des laufenden 30-Minuten-Abschnitts und
        // beginnt bei jeder Benachrichtigung von vorn. Die Farbe zeigt, in
        // welchem Abschnitt man ist.
        const minutesInBlock = ((minutesExpired % notifyEveryMinutes) + notifyEveryMinutes) % notifyEveryMinutes
        // Auf ein Zehntelprozent gerundet, das sind knapp zwei Sekunden.
        const width = (Math.round(minutesInBlock / notifyEveryMinutes * 1000) / 10) + "%"
        if (width !== shownWidth) {
            shownWidth = width
            progressBar.style.width = width
        }
        if (stopwatch.running()) {
            progressBar.classList.remove("bg-primary", "bg-success", "bg-warning")
            if (minutesExpired < notifyEveryMinutes) {
                progressBar.classList.add("bg-primary")
            } else if (minutesExpired < notifyEveryMinutes * 2) {
                progressBar.classList.add("bg-success")
            } else {
                progressBar.classList.add("bg-warning")
            }
        }
    }

    window.stopwatch = new Stopwatch({
        // Einmal pro Sekunde statt zehnmal. Die Anzeige hat eine Auflösung von
        // 0,01 Minuten, also 0,6 Sekunden, schneller zu ticken zeigt nichts
        // Neues und hält nur die CPU wach. Die Zeit selbst misst die Stoppuhr
        // über die Uhrzeit, sie wird dadurch nicht ungenauer.
        tickResolution: 1000,
        onTimeChanged: () => {
            updateTimerOutput()
        },
        onStateChanged: (running) => {
            if (running) {
                if (!progressBar.classList.contains("progress-bar-striped")) {
                    // Gestreift, aber ohne progress-bar-animated. Die Animation
                    // verschiebt das Streifenmuster endlos und zwingt den
                    // Browser, den Balken mit jedem Frame neu zu zeichnen, so
                    // lange die Erfassung läuft. Das war der größte Verbraucher.
                    progressBar.classList.add("progress-bar-striped")
                    progressBar.classList.remove("bg-secondary")
                    // Die Farbe setzt updateTimerOutput passend zum laufenden
                    // 30-Minuten-Abschnitt. Hier stand sie doppelt, mit den alten
                    // Schwellen 25 und 60.
                    updateTimerOutput()
                }
            } else {
                if (progressBar.classList.contains("progress-bar-striped")) {
                    progressBar.className = ""
                    progressBar.classList.add("bg-secondary")
                }
            }
        }
    })

    document.getElementById("btn-start").addEventListener("click", (event) => {
        event.preventDefault()
        start()
    })
    document.getElementById("btn-pause").addEventListener("click", (event) => {
        event.preventDefault()
        window.stopwatch.stop()
        saveState()
        window.armIdleAlert()
    })
    document.getElementById("btn-reset").addEventListener("click", (event) => {
        event.preventDefault()
        additionalMinutes = 0
        // Die Uhr steht wieder auf null, also auch der nächste Meldezeitpunkt.
        nextNotificationAt = notifyEveryMinutes
        window.stopwatch.reset()
        clearState()
        window.armIdleAlert()
    })
    document.getElementById("btn-minus").addEventListener("click", (event) => {
        event.preventDefault()
        additionalMinutes = additionalMinutes - 5
        saveState()
        updateTimerOutput()
    })
    document.getElementById("btn-plus").addEventListener("click", (event) => {
        event.preventDefault()
        additionalMinutes = additionalMinutes + 5
        saveState()
        updateTimerOutput()
    })

    function start() {
        try {
            notifications.requestPermission()
        } catch (e) {
            console.log(e)
        }
        // Kein Zurücksetzen des Meldezeitpunkts: Nach einer Pause läuft die Zeit
        // weiter, die nächste Schwelle liegt also ohnehin voraus. Vorher wurde
        // hier pomodoroExpired zurückgesetzt, was nach jeder Pause erneut bei 25
        // Minuten meldete, obwohl die Uhr längst darüber stand.
        //
        // Die Untätigkeits-Erinnerung wird abgeräumt. Vorher blieb ihr Timeout
        // stehen und feuerte blind weiter. Dass er nichts anrichtete, lag nur an
        // der Prüfung in seinem Rumpf.
        window.clearIdleAlert()
        window.stopwatch.start()
        saveState()
    }

    // Warnung beim Verlassen oder Neuladen der Seite, solange auf der Stoppuhr
    // Zeit steht, die noch nicht gespeichert ist. Ob die Uhr läuft oder pausiert,
    // spielt keine Rolle, verloren ginge die Zeit in beiden Fällen. Den Text des
    // Dialogs legt der Browser fest, eigene Texte zeigen Browser nicht mehr an.
    let saving = false
    form.addEventListener("submit", () => {
        saving = true
    })
    window.addEventListener("beforeunload", (event) => {
        const unsavedMinutes = stopwatch.secondsExpired() / 60 + additionalMinutes
        if (!saving && Math.round(unsavedMinutes * 100) !== 0) {
            event.preventDefault()
            event.returnValue = ""
        }
    })

    window.stopAndAdd = () => {
        // form.submit() löst kein submit-Ereignis aus, also hier markieren.
        saving = true
        if (!durationInput.value) {
            durationInput.value = 0
        }
        if (!stopwatchOutput.value) {
            stopwatchOutput.value = 0
        }
        const hours = parseFloat(durationInput.value.replace(",", ".")) + parseFloat(stopwatchOutput.value) / 60
        // Auf die nächste volle Viertelstunde aufrunden. Das Epsilon fängt
        // Gleitkommareste ab, damit 0.25 nicht zu 0.5 wird.
        const duration = (Math.ceil(hours * 4 - 1e-9) / 4).toFixed(2)
        durationInput.value = "" + duration
        stopwatchOutput.value = 0
        // Die Zeit steht jetzt im Formular. Schlägt das Speichern fehl, zeigt
        // die Seite das Feld Dauer mit diesem Wert wieder an.
        clearState()
        form.submit()
    }
    // Erinnerung alle 15 Minuten, solange die Stoppuhr steht. Vorher war es ein
    // einmaliger setTimeout nach 5 Minuten: Wer die Uhr pausierte und vergaß,
    // bekam genau eine Erinnerung und danach nie wieder eine.
    const idleEveryMinutes = 15

    window.armIdleAlert = () => {
        clearInterval(window.idleInterval)
        window.idleInterval = setInterval(() => {
            if (stopwatch.running()) {
                // Sicherheitsnetz. Sollte das Abräumen beim Start je ausbleiben,
                // beendet sich das Intervall hier selbst, statt eine laufende
                // Uhr als untätig zu melden.
                clearInterval(window.idleInterval)
                return
            }
            notifications.show("No timer running", "<?= h($timeTracking->task->name) ?>")
        }, 1000 * 60 * idleEveryMinutes)
    }

    window.clearIdleAlert = () => {
        clearInterval(window.idleInterval)
    }

    notifications.requestPermission()
    window.armIdleAlert()
    pruneStaleStates()
    restoreState()
    updateTimerOutput()
</script>
