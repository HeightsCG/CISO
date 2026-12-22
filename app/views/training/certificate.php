<div class="page page--list">
    <header class="headline">
        <div class="headline__text">
            <h1 class="headline__title">My Certificates</h1>
        </div>
    </header>

    <div class="panel listpage">
        <div class="panel__body panel__body--flush listpage__body">
            <?php if (count($this->certificates) === 0) { ?>
            <p class="tiles__empty">You have no certificates yet.</p>
            <?php } else { ?>
            <table class="data listpage__table results__table">
                <thead>
                    <tr>
                        <th scope="col">Certificate</th>
                        <th scope="col" class="results__hide-sm">Number</th>
                        <th scope="col">Issued</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($this->certificates as $row) { ?>
                    <tr class="rowlink">
                        <td><a class="rowlink__a listpage__name" href="/training/certificate/id/<?php echo (int) $row['id']; ?>" target="_blank" rel="noopener"><?php echo htmlspecialchars($row['certificate_title'], ENT_QUOTES, 'UTF-8'); ?></a><?php if ($row['period_label'] !== '') { ?><span class="listpage__sub"><?php echo htmlspecialchars($row['period_label'], ENT_QUOTES, 'UTF-8'); ?></span><?php } ?></td>
                        <td class="results__hide-sm"><?php echo htmlspecialchars($row['certificate_number'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td class="results__nowrap"><?php echo date('M j, Y', strtotime($row['issued_at'])); ?></td>
                    </tr>
                    <?php } ?>
                </tbody>
            </table>
            <?php } ?>
        </div>
    </div>
</div>
