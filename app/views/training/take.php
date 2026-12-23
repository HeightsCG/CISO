<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<?php echo CSRF::meta(); ?>
<title><?php echo htmlspecialchars(($this->expired ? 'Training' : $this->take['title']).' | '.html_entity_decode((string) $this->firm_name, ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8'); ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/2.1.4/toastr.min.css">
<link rel="stylesheet" href="/css/site.css?v=<?php echo (int) @filemtime(Main::app_path().'/public/css/site.css'); ?>">
<script src="https://code.jquery.com/jquery-4.0.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/2.1.4/toastr.min.js"></script>
<script src="https://kit.fontawesome.com/5ec0dddd80.js" crossorigin="anonymous"></script>
<script src="/js/api.data.js?v=<?php echo (int) @filemtime(Main::app_path().'/public/js/api.data.js'); ?>"></script>
<script src="/js/site.js?v=<?php echo (int) @filemtime(Main::app_path().'/public/js/site.js'); ?>"></script>
</head>
<?php if ($this->expired) { ?>
<body>
<div class="errpage">
    <div class="panel errpage__card">
        <h1 class="page__title">This training link has expired</h1>
        <p class="errpage__body">Training links work until the training is due. Ask the person who sent it if you need a new one.</p>
    </div>
</div>
</body>
<?php } else { ?>
<body class="app takepage">
<main class="take">
    <header class="take__head">
        <h1 class="take__title"><?php echo htmlspecialchars($this->take['title'], ENT_QUOTES, 'UTF-8'); ?></h1>
        <?php if ($this->take['due'] !== '' && !$this->take['finished']) { ?>
        <p class="take__due">Due <?php echo htmlspecialchars($this->take['due'], ENT_QUOTES, 'UTF-8'); ?></p>
        <?php } ?>
    </header>

    <div class="take__body">
        <div class="take__stage<?php echo $this->take['video_url'] === '' ? ' take__stage--empty' : ''; ?>">
            <?php if ($this->take['video_url'] !== '') { ?>
            <video class="take__video" id="take_video" src="<?php echo htmlspecialchars($this->take['video_url'], ENT_QUOTES, 'UTF-8'); ?>" controls playsinline preload="metadata" controlslist="nodownload noplaybackrate" disablepictureinpicture></video>
            <?php } else { ?>
            <div class="emptyset">
                <span class="emptyset__icon"><i class="fa-regular fa-film" aria-hidden="true"></i></span>
                <p class="emptyset__title">No Video</p>
                <?php if ($this->take['preview']) { ?>
                <p class="emptyset__text">The video you upload to this module plays here.</p>
                <?php } ?>
            </div>
            <?php } ?>
        </div>

        <div class="take__side" id="take_side"<?php echo $this->take['module_details'] === '' || $this->take['video_done'] || $this->take['finished'] ? ' hidden' : ''; ?>>
            <?php if ($this->take['module_details'] !== '') { ?>
            <section class="take__card" id="take_details">
                <div class="take__scroll">
                    <h2 class="take__prompt">Details</h2>
                    <p class="take__text take__copy"><?php echo htmlspecialchars($this->take['module_details'], ENT_QUOTES, 'UTF-8'); ?></p>
                </div>
                <?php if ($this->take['video_url'] === '' && !$this->take['preview']) { ?>
                <div class="take__foot">
                    <button type="button" class="btn btn--primary btn--pill" id="take_continue">Continue</button>
                </div>
                <?php } ?>
            </section>
            <?php } ?>

            <?php foreach ($this->take['questions'] as $position => $question) { ?>
            <section class="take__card take__question" data-number="<?php echo (int) $question['question_number']; ?>" data-answered="<?php echo $question['answered'] ? '1' : '0'; ?>" hidden>
                <div class="take__scroll">
                    <h2 class="take__prompt" tabindex="-1"><?php echo htmlspecialchars($question['question_text'], ENT_QUOTES, 'UTF-8'); ?></h2>
                    <div class="take__choices">
                        <?php foreach ($question['choices'] as $choice) { ?>
                        <button type="button" class="take__choice" data-index="<?php echo (int) $choice['index']; ?>"><span class="take__radio" aria-hidden="true"></span><span><?php echo htmlspecialchars($choice['text'], ENT_QUOTES, 'UTF-8'); ?></span></button>
                        <?php } ?>
                    </div>
                    <div class="take__result" role="status" hidden>
                        <p class="take__verdict"></p>
                        <p class="take__explanation"></p>
                    </div>
                </div>
                <div class="take__foot" hidden>
                    <button type="button" class="btn btn--primary btn--pill take__next"><?php echo $position + 1 < count($this->take['questions']) ? 'Next Question' : 'Finish'; ?></button>
                </div>
            </section>
            <?php } ?>

            <section class="take__card take__card--center" id="take_done" hidden>
                <span class="emptyset__icon take__donemark"><i class="fa-regular fa-check" aria-hidden="true"></i></span>
                <h2 class="take__prompt" tabindex="-1">You&rsquo;re done</h2>
                <p class="take__text">Your training for this month is finished.</p>
            </section>
        </div>
    </div>
</main>

<script>
$(document).ready(function () {

    var target = {
        token: <?php echo json_encode((string) $this->token, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
        preview_module_id: <?php echo (int) $this->preview_module_id; ?>
    };
    var unlocked = <?php echo $this->take['video_done'] || $this->take['finished'] ? 'true' : 'false'; ?>;
    var video = document.getElementById('take_video');
    var furthest = 0;

    function show_step(focus) {

        var next = $('.take__question[data-answered="0"]').first();
        var card = next.length === 0 ? $('#take_done') : next;

        $('#take_side').prop('hidden', false);
        $('.take__card').prop('hidden', true);
        card.prop('hidden', false);

        if (focus) {
            card.find('.take__prompt')[0].focus();
        }
    }

    function unlock() {
        unlocked = true;
        show_step(true);
    }

    function video_done() {

        ApiDataSvc.apiCall('post', 'training_take_video_done', {
            token: target.token,
            preview_module_id: target.preview_module_id
        }, function (data) {

            var obj = JSON.parse(data);

            set_loading('#take_continue', false);

            if (obj.success) {
                unlock();
            } else {
                toastr.error(obj.message);
            }
        });
    }

    if (unlocked) {
        show_step(false);
    } else if (video === null && target.token !== '' && $('#take_details').length === 0) {
        video_done();
    }

    $('#take_continue').click(function () {
        set_loading('#take_continue', true);
        video_done();
    });

    if (!unlocked && video !== null) {

        video.addEventListener('timeupdate', function () {
            if (!video.seeking && video.currentTime > furthest && video.currentTime - furthest < 2) {
                furthest = video.currentTime;
            }
        });

        video.addEventListener('seeking', function () {
            if (!unlocked && video.currentTime > furthest + 0.5) {
                video.currentTime = furthest;
            }
        });

        video.addEventListener('ended', function () {

            if (unlocked) {
                return;
            }

            if (video.duration && furthest < video.duration - 2) {
                video.currentTime = furthest;
                return;
            }

            video_done();
        });
    }

    $('.take__choice').click(function () {

        var button = $(this);
        var question = button.closest('.take__question');

        if (!unlocked || question.attr('data-answering') === '1' || question.find('.take__result').is(':visible')) {
            return;
        }

        question.attr('data-answering', '1');
        question.find('.take__choice').prop('disabled', true);
        button.addClass('is-chosen').find('.take__radio').html('<i class="fa-regular fa-spinner-third fa-spin"></i>');

        ApiDataSvc.apiCall('post', 'training_take_answer', {
            token: target.token,
            preview_module_id: target.preview_module_id,
            question_number: question.data('number'),
            choice_index: button.data('index')
        }, function (data) {

            var obj = JSON.parse(data);

            button.find('.take__radio').empty();
            question.attr('data-answering', '0');

            if (obj.success) {
                button.addClass(obj.is_correct ? 'is-right' : 'is-wrong').find('.take__radio').html('<i class="fa-solid ' + (obj.is_correct ? 'fa-check' : 'fa-xmark') + '"></i>');
                question.find('.take__verdict').text(obj.is_correct ? 'Correct' : 'Incorrect');
                question.find('.take__explanation').text(obj.explanation);
                question.find('.take__result').addClass(obj.is_correct ? 'is-right' : 'is-wrong').prop('hidden', false);
                question.find('.take__foot').prop('hidden', false);
                question.find('.take__next')[0].focus();
                question.find('.take__result')[0].scrollIntoView({
                    block: 'nearest'
                });
            } else {
                button.removeClass('is-chosen');
                question.find('.take__choice').prop('disabled', false);
                toastr.error(obj.message);
            }
        });
    });

    $('.take__next').click(function () {
        $(this).closest('.take__question').attr('data-answered', '1');
        show_step(true);
    });

});
</script>
</body>
<?php } ?>
</html>
