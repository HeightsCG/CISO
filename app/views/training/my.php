<div class="page page--list">
    <header class="headline">
        <div class="headline__text">
            <h1 class="headline__title">My Training</h1>
            <?php if ($this->has_active) { ?>
            <p class="headline__sub"><?php if (count($this->overdue) > 0) { ?><span class="status status--critical"></span><?php echo count($this->overdue); ?> Overdue<?php } elseif (count($this->current) > 0) { ?><span class="status status--info"></span><?php echo count($this->current); ?> To Do<?php } else { ?><span class="status status--ok"></span>All Caught Up<?php } ?></p>
            <?php } ?>
        </div>
        <?php if ($this->has_record) { ?>
        <div class="headline__actions">
            <?php if ($this->is_manager) { ?>
            <a class="btn btn--secondary btn--pill" href="/training/team"><i class="fa-regular fa-users" aria-hidden="true"></i> My Team</a>
            <?php } ?>
            <a class="btn btn--secondary btn--pill" href="/training/certificate"><i class="fa-regular fa-award" aria-hidden="true"></i> My Certificates</a>
        </div>
        <?php } ?>
    </header>

    <?php if (!$this->has_record) { ?>
    <div class="panel">
        <div class="panel__body">
            <p class="tiles__empty">You have no training assigned.</p>
        </div>
    </div>
    <?php } elseif (!$this->has_active) { ?>
    <div class="panel">
        <div class="panel__body">
            <p class="tiles__empty">Your training is paused. Nothing is due.</p>
        </div>
    </div>
    <?php } else { ?>

    <?php if (count($this->overdue) > 0) { ?>
    <div class="panel mytraining__section">
        <div class="panel__head">
            <h2 class="panel__title">Overdue</h2>
            <span class="panel__count"><?php echo count($this->overdue); ?></span>
        </div>
        <div class="panel__body panel__body--flush mytraining__body">
            <table class="data">
                <thead>
                    <tr>
                        <th scope="col">Training</th>
                        <th scope="col">Program</th>
                        <th scope="col">Was Due</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($this->overdue as $row) { ?>
                    <tr class="rowlink">
                        <td><a class="rowlink__a listpage__name" href="/training/take/id/<?php echo (int) $row['id']; ?>"><?php echo htmlspecialchars($row['module_title'], ENT_QUOTES, 'UTF-8'); ?></a></td>
                        <td><?php echo htmlspecialchars($row['program_title'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td class="mytraining__due--overdue"><?php echo date('M j, Y', strtotime($row['due_at'])); ?></td>
                    </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php } ?>

    <div class="panel mytraining__section">
        <div class="panel__head">
            <h2 class="panel__title">Current</h2>
            <span class="panel__count"><?php echo count($this->current); ?></span>
        </div>
        <div class="panel__body panel__body--flush mytraining__body">
            <?php if (count($this->current) === 0) { ?>
            <p class="tiles__empty">Nothing to do right now.</p>
            <?php } else { ?>
            <table class="data">
                <thead>
                    <tr>
                        <th scope="col">Training</th>
                        <th scope="col">Program</th>
                        <th scope="col">Status</th>
                        <th scope="col">Due</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($this->current as $row) { ?>
                    <tr class="rowlink">
                        <td><a class="rowlink__a listpage__name" href="/training/take/id/<?php echo (int) $row['id']; ?>"><?php echo htmlspecialchars($row['module_title'], ENT_QUOTES, 'UTF-8'); ?></a></td>
                        <td><?php echo htmlspecialchars($row['program_title'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><span class="status <?php echo $row['assignment_status'] === 'In Progress' ? 'status--moderate' : 'status--info'; ?>"></span><?php echo $row['assignment_status'] === 'In Progress' ? 'In Progress' : 'Not Started'; ?></td>
                        <td><?php echo date('M j, Y', strtotime($row['due_at'])); ?></td>
                    </tr>
                    <?php } ?>
                </tbody>
            </table>
            <?php } ?>
        </div>
    </div>

    <div class="panel mytraining__section">
        <div class="panel__head">
            <h2 class="panel__title">Past</h2>
            <span class="panel__count"><?php echo count($this->past); ?></span>
        </div>
        <div class="panel__body panel__body--flush mytraining__body">
            <?php if (count($this->past) === 0) { ?>
            <p class="tiles__empty">No completed training yet.</p>
            <?php } else { ?>
            <table class="data">
                <thead>
                    <tr>
                        <th scope="col">Training</th>
                        <th scope="col">Program</th>
                        <th scope="col" class="num">Score</th>
                        <th scope="col">Completed</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($this->past as $row) { ?>
                    <tr class="rowlink">
                        <td><a class="rowlink__a listpage__name" href="/training/take/id/<?php echo (int) $row['id']; ?>"><?php echo htmlspecialchars($row['module_title'], ENT_QUOTES, 'UTF-8'); ?></a></td>
                        <td><?php echo htmlspecialchars($row['program_title'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td class="num"><?php if ($row['best_score'] !== null) { echo htmlspecialchars(rtrim(rtrim((string) $row['best_score'], '0'), '.'), ENT_QUOTES, 'UTF-8').'%'; } ?></td>
                        <td><?php if (!empty($row['completed_at'])) { echo date('M j, Y', strtotime($row['completed_at'])); } ?></td>
                    </tr>
                    <?php } ?>
                </tbody>
            </table>
            <?php } ?>
        </div>
    </div>
    <?php } ?>
</div>
