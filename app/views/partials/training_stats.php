<?php if ($this->stats !== null) { ?>
<section class="panel tstats" aria-label="Training summary">
    <?php foreach ($this->stats as $figure) { ?>
    <div class="tstats__item">
        <span class="tstats__label"><?php echo $figure['label']; ?></span>
        <span class="tstats__value<?php echo $figure['is_alert'] ? ' is-alert' : ''; ?>"><?php echo $figure['value']; ?></span>
        <span class="tstats__detail"><?php echo $figure['detail']; ?></span>
    </div>
    <?php } ?>
</section>
<?php } ?>
