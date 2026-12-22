<div class="page player">
    <header class="headline">
        <div class="headline__text">
            <h1 class="headline__title"><?php echo htmlspecialchars($this->player['title'], ENT_QUOTES, 'UTF-8'); ?></h1>
        </div>
    </header>

    <div class="panel player__panel">
        <div class="panel__head player__head">
            <span class="player__step-label" id="player_step_label">Loading&hellip;</span>
            <div class="player__bar" id="player_bar" role="progressbar" aria-label="Progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><span class="player__bar-fill" id="player_bar_fill"></span></div>
            <div class="player__meta">
                <?php if ($this->player['mode'] === 'preview') { ?>
                <span class="badge badge--inactive">Preview</span>
                <?php } ?>
                <?php if ($this->player['mode'] === 'live' && $this->player['due'] !== '') { ?>
                <span class="player__due">Due <?php echo htmlspecialchars($this->player['due'], ENT_QUOTES, 'UTF-8'); ?></span>
                <?php } ?>
                <?php if ($this->player['mode'] === 'readonly' && $this->player['completed_on'] !== '') { ?>
                <span class="status status--ok">Completed <?php echo htmlspecialchars($this->player['completed_on'], ENT_QUOTES, 'UTF-8'); ?></span>
                <?php } ?>
                <?php if ($this->player['minutes'] > 0) { ?>
                <span class="player__minutes">About <?php echo (int) $this->player['minutes']; ?> Minutes</span>
                <?php } ?>
            </div>
        </div>
        <div class="panel__body player__step" id="player_step"></div>
        <div class="visually-hidden" id="player_live" aria-live="polite" role="status"></div>
        <div class="player__nav" id="player_nav" hidden>
            <button type="button" class="btn btn--secondary player__navbtn" id="player_back"><i class="fa-regular fa-arrow-left" aria-hidden="true"></i> Back</button>
            <button type="button" class="btn btn--primary player__navbtn" id="player_next">Next <i class="fa-regular fa-arrow-right" aria-hidden="true"></i></button>
        </div>
    </div>
</div>

<script type="application/json" id="player_data"><?php echo json_encode($this->player, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
<script src="/js/training.player.js?v=<?php echo (int) @filemtime(Main::app_path().'/public/js/training.player.js'); ?>"></script>
