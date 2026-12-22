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
<body class="paypage">
<div class="page paypage__page take">
    <header class="headline">
        <div class="headline__text">
            <h1 class="headline__title"><?php echo htmlspecialchars($this->take['title'], ENT_QUOTES, 'UTF-8'); ?></h1>
        </div>
    </header>

    <?php if ($this->take['video_url'] !== '') { ?>
    <video class="take__video" id="take_video" src="<?php echo htmlspecialchars($this->take['video_url'], ENT_QUOTES, 'UTF-8'); ?>" controls playsinline preload="metadata" controlslist="nodownload noplaybackrate" disablepictureinpicture></video>
    <p class="take__lock" id="take_lock"<?php echo $this->take['video_done'] || $this->take['finished'] ? ' hidden' : ''; ?>><i class="fa-regular fa-lock" aria-hidden="true"></i> The questions appear when the video ends.</p>
    <?php } ?>

    <?php $count = count($this->take['questions']); ?>
    <?php foreach ($this->take['questions'] as $position => $question) { ?>
    <section class="panel take__question" data-number="<?php echo (int) $question['question_number']; ?>" data-answered="<?php echo $question['answered'] ? '1' : '0'; ?>" hidden>
        <div class="panel__head">
            <h2 class="panel__title"><?php echo $count > 1 ? 'Question '.($position + 1).' of '.$count : 'Question'; ?></h2>
        </div>
        <div class="panel__body">
            <p class="take__prompt"><?php echo htmlspecialchars($question['question_text'], ENT_QUOTES, 'UTF-8'); ?></p>
            <div class="take__choices">
                <?php foreach ($question['choices'] as $choice) { ?>
                <button type="button" class="btn btn--secondary take__choice<?php echo $question['answered'] && $choice['text'] === $question['chosen_text'] ? ($question['is_correct'] ? ' is-right' : ' is-wrong') : ''; ?>" data-index="<?php echo (int) $choice['index']; ?>"<?php echo $question['answered'] ? ' disabled' : ''; ?>><?php echo htmlspecialchars($choice['text'], ENT_QUOTES, 'UTF-8'); ?></button>
                <?php } ?>
            </div>
            <div class="take__result"<?php echo $question['answered'] ? '' : ' hidden'; ?>>
                <span class="status <?php echo $question['is_correct'] ? 'status--ok' : 'status--critical'; ?>"><?php echo $question['is_correct'] ? 'Correct' : 'Incorrect'; ?></span>
                <p class="take__explanation"><?php echo htmlspecialchars($question['explanation'], ENT_QUOTES, 'UTF-8'); ?></p>
                <button type="button" class="btn btn--primary btn--pill take__next"><?php echo $position + 1 < $count ? 'Next Question' : 'Finish'; ?></button>
            </div>
        </div>
    </section>
    <?php } ?>

    <div class="panel take__done" id="take_done" hidden>
        <div class="emptyset">
            <span class="emptyset__icon"><i class="fa-regular fa-check" aria-hidden="true"></i></span>
            <p class="emptyset__title">Done</p>
            <p class="emptyset__text">You&rsquo;re finished for this month.</p>
        </div>
    </div>
</div>

<script>
$(document).ready(function () {

    var target = {
        token: <?php echo json_encode((string) $this->token, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
        preview_module_id: <?php echo (int) $this->preview_module_id; ?>
    };
    var unlocked = <?php echo $this->take['video_done'] || $this->take['finished'] || $this->take['video_url'] === '' ? 'true' : 'false'; ?>;
    var video = document.getElementById('take_video');
    var furthest = 0;

    function show_step() {

        var next = $('.take__question[data-answered="0"]').first();

        $('.take__question').prop('hidden', true);

        if (next.length === 0) {
            $('#take_done').prop('hidden', false);
            return;
        }

        next.prop('hidden', false);
        next[0].scrollIntoView({
            behavior: 'smooth',
            block: 'start'
        });
    }

    function unlock() {
        unlocked = true;
        $('#take_lock').prop('hidden', true);
        show_step();
    }

    if (unlocked) {
        show_step();
    } else if (video !== null) {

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

            ApiDataSvc.apiCall('post', 'training_take_video_done', {
                token: target.token,
                preview_module_id: target.preview_module_id
            }, function (data) {

                var obj = JSON.parse(data);

                if (obj.success) {
                    unlock();
                } else {
                    toastr.error(obj.message);
                }
            });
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
        set_loading(button, true);

        ApiDataSvc.apiCall('post', 'training_take_answer', {
            token: target.token,
            preview_module_id: target.preview_module_id,
            question_number: question.data('number'),
            choice_index: button.data('index')
        }, function (data) {

            var obj = JSON.parse(data);

            set_loading(button, false);
            question.attr('data-answering', '0');

            if (obj.success) {
                button.addClass(obj.is_correct ? 'is-right' : 'is-wrong');
                question.find('.take__result .status').text(obj.is_correct ? 'Correct' : 'Incorrect').toggleClass('status--ok', obj.is_correct).toggleClass('status--critical', !obj.is_correct);
                question.find('.take__explanation').text(obj.explanation);
                question.find('.take__result').prop('hidden', false);
            } else {
                question.find('.take__choice').prop('disabled', false);
                toastr.error(obj.message);
            }
        });
    });

    $('.take__next').click(function () {
        $(this).closest('.take__question').attr('data-answered', '1');
        show_step();
    });

});
</script>
</body>
<?php } ?>
</html>
