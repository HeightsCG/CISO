<div class="page page--list">
    <h1 class="visually-hidden">Modules</h1>

    <header class="tabrow">
        <?php require Main::app_path().'/app/views/partials/training_submenu.php'; ?>
        <div class="headline__actions">
            <button type="button" class="btn btn--primary btn--add" data-bs-toggle="modal" data-bs-target="#module_add_modal" aria-label="New Module" title="New Module"><i class="fa-regular fa-plus"></i></button>
        </div>
    </header>

    <div class="panel listpage">
        <div class="panel__head roster__toolbar">
            <input type="search" id="module_search" class="input roster__search" placeholder="Search modules" autocomplete="off" spellcheck="false" aria-label="Search modules">
            <div class="roster__filters">
                <div class="segmented" id="module_filter" role="group" aria-label="Show modules" hidden>
                    <button type="button" class="segmented__btn is-on" data-show="" aria-pressed="true"></button>
                    <button type="button" class="segmented__btn" data-show="Published" aria-pressed="false"></button>
                    <button type="button" class="segmented__btn" data-show="Draft" aria-pressed="false"></button>
                </div>
            </div>
        </div>
        <div class="panel__body panel__body--flush listpage__body listpage__body--empty">
            <div class="mlib" id="modules_list" hidden></div>
            <p class="tiles__empty" id="modules_loading"><i class="fa-regular fa-spinner-third fa-spin" aria-hidden="true"></i> Loading modules&hellip;</p>
            <div class="emptyset" id="modules_empty" hidden>
                <span class="emptyset__icon"><i class="fa-regular fa-film" aria-hidden="true"></i></span>
                <p class="emptyset__title" id="modules_empty_title"></p>
                <p class="emptyset__text" id="modules_empty_text"></p>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" data-bs-backdrop="static" id="module_add_modal" tabindex="-1" aria-labelledby="module_add_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="module_add_title">New Module</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-12 form-group">
                        <label for="module_title">Title</label>
                        <input type="text" class="form-control" id="module_title" maxlength="150">
                    </div>
                    <div class="col-md-12 form-group">
                        <label for="module_details">Details</label>
                        <textarea class="form-control" id="module_details" rows="10" maxlength="10000"></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn--secondary me-auto" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="do_module_create" class="btn btn--primary">Create Module</button>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function () {

    var MEMORY = page_memory('modules');
    var modules = [];

    function build() {

        var html = '';

        for (var i = 0; i < modules.length; i++) {

            html += '<a class="mlib__item" href="/training/module/id/' + modules[i].id + '" data-index="' + i + '">'
                + '<span class="mlib__frame">';

            if (modules[i].video_url === '') {
                html += '<span class="mlib__blank"><i class="fa-regular fa-film" aria-hidden="true"></i> No Video</span>';
            } else {
                html += '<video class="mlib__video" data-src="' + esc(modules[i].video_url) + '#t=2" preload="metadata" muted loop playsinline tabindex="-1" aria-hidden="true"></video>'
                    + '<span class="mlib__time" hidden></span>';
            }

            html += '</span>'
                + '<span class="mlib__title">' + esc(modules[i].title) + '</span>';

            if (modules[i].module_details !== '') {
                html += '<span class="mlib__text">' + esc(modules[i].module_details) + '</span>';
            }

            if (modules[i].module_status === 'Published') {
                html += '<span class="mlib__live"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> Published</span>';
            }

            html += '</a>';
        }

        $('#modules_list').html(html);

        var watcher = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    entry.target.src = entry.target.getAttribute('data-src');
                    watcher.unobserve(entry.target);
                }
            });
        }, {
            rootMargin: '200px'
        });

        $('.mlib__video').each(function () {

            this.muted = true;

            $(this).on('loadedmetadata', function () {
                var seconds = Math.round(this.duration);
                if (isFinite(seconds)) {
                    $(this).siblings('.mlib__time').text(Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2, '0')).prop('hidden', false);
                }
            });

            watcher.observe(this);
        });
    }

    function render() {

        var term = $('#module_search').val().trim().toLowerCase();
        var show = $('#module_filter .is-on').attr('data-show');
        var shown = 0;
        var published = 0;

        $('.mlib__item').each(function () {

            var module = modules[Number($(this).attr('data-index'))];
            var match = (term === '' || (module.title + ' ' + module.module_details).toLowerCase().indexOf(term) !== -1)
                && (show === '' || module.module_status === show);

            $(this).prop('hidden', !match);

            if (match) {
                shown++;
            }

            if (module.module_status === 'Published') {
                published++;
            }
        });

        $('#module_filter [data-show=""]').text('All ' + modules.length);
        $('#module_filter [data-show="Published"]').text('Published ' + published);
        $('#module_filter [data-show="Draft"]').text('Draft ' + (modules.length - published));
        $('#module_filter').prop('hidden', modules.length === 0);
        $('#modules_list').prop('hidden', shown === 0);
        $('#modules_loading').prop('hidden', true);
        $('#modules_empty').prop('hidden', shown > 0);
        $('#modules_empty_title').text(modules.length === 0 ? 'No Modules' : 'No Matches');
        $('#modules_empty_text').text(modules.length === 0 ? 'Modules you build appear here.' : 'No modules match.');
    }

    $('#module_filter').on('click', '.segmented__btn', function () {
        $('#module_filter .segmented__btn').removeClass('is-on').attr('aria-pressed', 'false');
        $(this).addClass('is-on').attr('aria-pressed', 'true');
        MEMORY.set('show', $(this).attr('data-show'));
        render();
    });

    $('#module_filter .segmented__btn').each(function () {
        var on = $(this).attr('data-show') === MEMORY.get('show', '');
        $(this).toggleClass('is-on', on).attr('aria-pressed', String(on));
    });

    $('#modules_list').on('mouseenter focusin', '.mlib__item', function () {

        var video = $(this).find('.mlib__video')[0];

        if (video && video.paused && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            video.play().catch(function () {
                return;
            });
        }
    });

    $('#modules_list').on('mouseleave focusout', '.mlib__item', function () {

        var video = $(this).find('.mlib__video')[0];

        if (video && !video.paused) {
            video.pause();
            video.currentTime = 2;
        }
    });

    $('#module_search').val(MEMORY.get('search', '')).on('input', function () {
        MEMORY.set('search', $(this).val());
        render();
    });

    $('#module_add_modal').on('shown.bs.modal', function () {
        $('#module_details').val('');
        $('#module_title').val('').removeClass('is-invalid').focus();
    });

    $('#module_title').on('keydown', function (e) {
        if (e.key === 'Enter') {
            $('#do_module_create').click();
        }
    });

    $('#do_module_create').click(function () {

        var name = $('#module_title').val().trim();

        $('#module_title').removeClass('is-invalid');

        if (name === '') {
            $('#module_title').addClass('is-invalid').focus();
            toastr.error('Enter a title.');
            return;
        }

        set_loading('#do_module_create', true);

        ApiDataSvc.apiCall('post', 'training_library_create', {
            title: name,
            module_details: $('#module_details').val().trim()
        }, function (data) {

            var obj = JSON.parse(data);

            if (obj.success) {
                window.location.href = '/training/module/id/' + obj.module_id;
            } else {
                set_loading('#do_module_create', false);
                toastr.error(obj.message);
            }
        });
    });

    ApiDataSvc.apiCall('post', 'training_library_list', {}, function (data) {

        var obj = JSON.parse(data);

        if (obj.success) {
            modules = obj.modules;
            build();
            render();
            MEMORY.scroll('.listpage__body');
        } else {
            toastr.error(obj.message);
        }
    });

});
</script>
