<?php
/**
 * @var \App\View\AppView $this
 * @var iterable<\App\Model\Entity\TimeTracking> $timeTrackings
 * @var \App\Model\Entity\Project $project
 */
$shortcut = $project->customer ? $project->customer->shortcut : '';
$fileName = trim("Time Trackings " . $shortcut . " " . $project->name);
$this->assign('title', $fileName);
$this->start('css');
?>
<style>
    .timeTrackings.index table td,
    .timeTrackings.index table th {
        padding-right: 0.5rem;
    }

    .timeTrackings.index table td:last-child,
    .timeTrackings.index table th:last-child {
        padding-right: 0;
    }
</style>
<?php $this->end(); ?>
<div class="timeTrackings index content">
    <h3 class="mt-5">
        <?= __('Time Trackings') ?>
        <?php if ($shortcut): ?>
            <?= h($shortcut) ?> -
        <?php endif; ?>
        <?= $this->Html->link($project->name, ['controller' => 'Projects', 'action' => 'view', $project->id]) ?>
    </h3>
    <p>Stefan Haack</p>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th><?= __('Created') ?></th>
                    <th><?= __('Task') ?></th>
                    <th><?= __('Service') ?></th>
                    <th class="text-end"><?= __('Duration') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($timeTrackings as $timeTracking):
                    if(!$timeTracking->duration) {
                        continue;
                    }
                    ?>
                <tr>
                    <td><?= $this->Html->link($timeTracking->created, ['action' => 'track', $timeTracking->id]) ?></td>
                    <td class="<?= $timeTracking->task->name ? "" : "fst-italic" ?>"><?= $timeTracking->hasValue('task') ? $this->Html->link($timeTracking->task->name ?: 'Diverses', ['controller' => 'Tasks', 'action' => 'view', $timeTracking->task->id]) : '' ?></td>
                    <td><?= $this->Html->link($timeTracking->task->service->name, ['controller' => 'Services', 'action' => 'view', $timeTracking->task->service->id]) ?></td>
                    <td class="text-end"><?= $this->Effort->hours($timeTracking->duration) ?></td>
                </tr>
                <?php endforeach; ?>

                <?php if (isset($totalDuration) && $totalDuration !== null): ?>
                <tr>
                    <td colspan="3" class="text-end"><strong><?= __('Erfasst') ?></strong></td>
                    <td class="text-end"><strong><?= $this->Effort->hours($totalDuration) ?></strong></td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if (isset($showPagination) && $showPagination): ?>
    <div class="paginator">
        <?php if ($this->Paginator->hasPage(2)) { ?>
            <ul class="pagination">
                <?= $this->Paginator->first('<< ' . __('first')) ?>
                <?= $this->Paginator->prev('< ' . __('previous')) ?>
                <?= $this->Paginator->numbers() ?>
                <?= $this->Paginator->next(__('next') . ' >') ?>
                <?= $this->Paginator->last(__('last') . ' >>') ?>
            </ul>
        <?php } ?>
        <p><?= $this->Paginator->counter(__('Page {{page}} of {{pages}}, showing {{current}} record(s) out of {{count}} total')) ?></p>
    </div>
    <?php endif; ?>
</div>
