<?php if ($this->stats !== null) { ?>
<section class="panel tprog">
    <div class="tprog__head">
        <h2 class="tprog__headline"><?php echo htmlspecialchars($this->stats['headline'], ENT_QUOTES, 'UTF-8'); ?></h2>
        <ul class="tprog__key">
            <?php foreach (array('Finished', 'Watched, Questions Left', 'Not Started', 'Missed') as $state) { ?>
            <li data-state="<?php echo $state; ?>"><?php echo $state; ?></li>
            <?php } ?>
        </ul>
    </div>
    <div class="tprog__list">
        <?php foreach ($this->stats['clients'] as $client) { ?>
        <a class="tprog__row" href="/clients/detail/id/<?php echo $client['id']; ?>">
            <span class="tprog__name"><?php echo htmlspecialchars($client['name'], ENT_QUOTES, 'UTF-8'); ?></span>
            <span class="tprog__bar">
                <?php foreach ($client['segments'] as $state => $count) { ?>
                <span class="tprog__part" data-state="<?php echo $state; ?>" style="flex-grow: <?php echo $count; ?>" title="<?php echo $state.': '.$count; ?>"></span>
                <?php } ?>
            </span>
            <span class="tprog__count"><?php echo number_format($client['finished']).' of '.number_format($client['sent']); ?> finished<?php if ($client['missed'] > 0) { ?><span class="tprog__missed"><?php echo number_format($client['missed']); ?> missed</span><?php } ?></span>
        </a>
        <?php } ?>
    </div>
</section>
<?php } ?>
