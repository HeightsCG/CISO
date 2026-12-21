<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<script>if (window.self !== window.top) { document.documentElement.classList.add("is-embed"); }</script>
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<?php echo CSRF::meta(); ?>
<?php echo Main::head_meta(); ?>
<title><?php echo Main::site_name(); ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/2.3.8/css/dataTables.bootstrap5.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/buttons/3.2.4/css/buttons.bootstrap5.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/2.1.4/toastr.min.css">
<link rel="stylesheet" href="/css/site.css?v=<?php echo (int) @filemtime(Main::app_path().'/public/css/site.css'); ?>">

<script src="https://code.jquery.com/jquery-4.0.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/2.3.8/js/dataTables.min.js"></script>
<script src="https://cdn.datatables.net/2.3.8/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/3.2.4/js/dataTables.buttons.min.js"></script>
<script src="https://cdn.datatables.net/buttons/3.2.4/js/buttons.bootstrap5.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/2.1.4/toastr.min.js"></script>
<script src="https://kit.fontawesome.com/5ec0dddd80.js" crossorigin="anonymous"></script>
<link rel="stylesheet" href="/css/training.css?v=<?php echo (int) @filemtime(Main::app_path().'/public/css/training.css'); ?>">
<link rel="stylesheet" href="/css/training-library.css?v=<?php echo (int) @filemtime(Main::app_path().'/public/css/training-library.css'); ?>">
<link rel="stylesheet" href="/css/training-programs.css?v=<?php echo (int) @filemtime(Main::app_path().'/public/css/training-programs.css'); ?>">
<link rel="stylesheet" href="/css/training-learners.css?v=<?php echo (int) @filemtime(Main::app_path().'/public/css/training-learners.css'); ?>">
<link rel="stylesheet" href="/css/training-schedule.css?v=<?php echo (int) @filemtime(Main::app_path().'/public/css/training-schedule.css'); ?>">
<link rel="stylesheet" href="/css/training-directory.css?v=<?php echo (int) @filemtime(Main::app_path().'/public/css/training-directory.css'); ?>">
<link rel="stylesheet" href="/css/training-results.css?v=<?php echo (int) @filemtime(Main::app_path().'/public/css/training-results.css'); ?>">
<script src="/js/api.data.js?v=<?php echo (int) @filemtime(Main::app_path().'/public/js/api.data.js'); ?>"></script>
<script src="/js/address.autocomplete.js?v=<?php echo (int) @filemtime(Main::app_path().'/public/js/address.autocomplete.js'); ?>"></script>
<script src="/js/site.js?v=<?php echo (int) @filemtime(Main::app_path().'/public/js/site.js'); ?>"></script>
<script src="/js/ai.assist.js?v=<?php echo (int) @filemtime(Main::app_path().'/public/js/ai.assist.js'); ?>"></script>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-select@1.14.0-beta3/dist/css/bootstrap-select.min.css">
<script src="https://cdn.jsdelivr.net/npm/bootstrap-select@1.14.0-beta3/dist/js/bootstrap-select.min.js"></script>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.css">
<script src="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.js"></script>

<script>
$(document).ready(function () {

    $("#nav_toggle").click(function(){
        $("#shell_nav").toggleClass("is-open");
    });

    $("#nav_backdrop").click(function(){
        $("#shell_nav").removeClass("is-open");
    });

    $("#logout").click(function(){
        window.location.href = '/logout';
    });

    $("#end_impersonation").click(function () {

        set_loading("#end_impersonation", true);

        ApiDataSvc.apiCall('post', 'end_impersonation', {}, function (data) {
            var obj = JSON.parse(data);
            if (obj.success) {
                window.location.href = '/admin/users';
            } else {
                set_loading("#end_impersonation", false);
                toastr.error(obj.message);
                window.location.href = '/';
            }
        });
    });

});
</script>
</head>
<body class="app<?php echo !empty($this->preview_client) ? ' is-portal-preview' : ''; ?>">

<div class="shell<?php echo (AiAssistant::configured() && !TrainingAccess::is_learner_role() && Session::get('ai_panel_open') !== 0) ? ' has-assist' : ''; ?>" id="shell">
    <aside class="shell__nav" id="shell_nav">
        <div class="shell__brand">
            <img class="shell__logo" src="/images/logo-light.png" alt="CISO.aero">
        </div>
        <nav class="shell__menu" aria-label="Primary">
            <div class="shell__group">
                <p class="shell__group-label">Menu</p>
                <?php if (TrainingAccess::is_learner_role() && empty($this->preview_client)) { ?>
                <a class="shell__link<?php echo $this->controller == 'training' ? ' is-active' : ''; ?>" href="/training/my">
                    <i class="fa-thin fa-graduation-cap"></i>
                    <span>My Training</span>
                </a>
                <?php } elseif (Session::get('user_type') === 'portal' || !empty($this->preview_client)) { ?>
                <a class="shell__link<?php echo ($this->controller == 'portal' && $this->method != 'invoices') ? ' is-active' : ''; ?>" href="/portal">
                    <i class="fa-thin fa-house"></i>
                    <span>Your Assessments</span>
                </a>
                <?php if (Session::get('user_type') === 'portal' || (int) Session::get('role_id') === 1) { ?>
                <a class="shell__link<?php echo ($this->controller == 'portal' && $this->method == 'invoices') ? ' is-active' : ''; ?>" href="/portal/invoices">
                    <i class="fa-thin fa-file-invoice-dollar"></i>
                    <span>Invoices</span>
                </a>
                <?php } ?>
                <?php if (Session::get('user_type') === 'portal' && TrainingAccess::has_learner_record()) { ?>
                <a class="shell__link<?php echo $this->controller == 'training' ? ' is-active' : ''; ?>" href="/training/my">
                    <i class="fa-thin fa-graduation-cap"></i>
                    <span>My Training</span>
                </a>
                <?php } ?>
                <?php } else { ?>
                <a class="shell__link<?php echo $this->controller == 'index' ? ' is-active' : ''; ?>" href="/">
                    <i class="fa-thin fa-house"></i>
                    <span>Dashboard</span>
                </a>
                <a class="shell__link<?php echo $this->controller == 'clients' ? ' is-active' : ''; ?>" href="/clients">
                    <i class="fa-thin fa-shield-halved"></i>
                    <span>Clients</span>
                </a>
                <a class="shell__link<?php echo $this->controller == 'assessments' ? ' is-active' : ''; ?>" href="/assessments">
                    <i class="fa-thin fa-clipboard-check"></i>
                    <span>Assessments</span>
                </a>
                <a class="shell__link<?php echo $this->controller == 'time' ? ' is-active' : ''; ?>" href="/time">
                    <i class="fa-thin fa-clock"></i>
                    <span>Time</span>
                </a>
                <a class="shell__link<?php echo ($this->controller == 'training' && !TrainingAccess::is_learner_page(Main::method_name())) ? ' is-active' : ''; ?>" href="/training">
                    <i class="fa-thin fa-graduation-cap"></i>
                    <span>Training</span>
                </a>
                <?php if ($this->controller == 'training' && !TrainingAccess::is_learner_page(Main::method_name())) { ?>
                <div class="shell__sub" aria-label="Training">
                    <a class="shell__sublink<?php echo in_array($this->method, array('index', 'program'), true) ? ' is-active' : ''; ?>" href="/training"<?php echo in_array($this->method, array('index', 'program'), true) ? ' aria-current="page"' : ''; ?>>Programs</a>
                    <a class="shell__sublink<?php echo in_array($this->method, array('templates'), true) ? ' is-active' : ''; ?>" href="/training/templates"<?php echo in_array($this->method, array('templates'), true) ? ' aria-current="page"' : ''; ?>>Templates</a>
                    <a class="shell__sublink<?php echo in_array($this->method, array('library', 'module', 'module_preview'), true) ? ' is-active' : ''; ?>" href="/training/library"<?php echo in_array($this->method, array('library', 'module', 'module_preview'), true) ? ' aria-current="page"' : ''; ?>>Library</a>
                    <a class="shell__sublink<?php echo in_array($this->method, array('learners', 'learner'), true) ? ' is-active' : ''; ?>" href="/training/learners"<?php echo in_array($this->method, array('learners', 'learner'), true) ? ' aria-current="page"' : ''; ?>>Learners</a>
                    <a class="shell__sublink<?php echo in_array($this->method, array('results'), true) ? ' is-active' : ''; ?>" href="/training/results"<?php echo in_array($this->method, array('results'), true) ? ' aria-current="page"' : ''; ?>>Results</a>
                    <a class="shell__sublink<?php echo in_array($this->method, array('directory'), true) ? ' is-active' : ''; ?>" href="/training/directory"<?php echo in_array($this->method, array('directory'), true) ? ' aria-current="page"' : ''; ?>>Directory Sync</a>
                    <a class="shell__sublink<?php echo in_array($this->method, array('emails'), true) ? ' is-active' : ''; ?>" href="/training/emails"<?php echo in_array($this->method, array('emails'), true) ? ' aria-current="page"' : ''; ?>>Email Log</a>
                </div>
                <?php } ?>
                <?php if (TrainingAccess::has_learner_record()) { ?>
                <a class="shell__link<?php echo ($this->controller == 'training' && TrainingAccess::is_learner_page(Main::method_name())) ? ' is-active' : ''; ?>" href="/training/my">
                    <i class="fa-thin fa-user-graduate"></i>
                    <span>My Training</span>
                </a>
                <?php } ?>
                <?php if ((int) Session::get('role_id') === 1) { ?>
                <a class="shell__link<?php echo ($this->controller == 'billing' && in_array($this->method, array('index', 'invoice', 'form'), true)) ? ' is-active' : ''; ?>" href="/billing">
                    <i class="fa-thin fa-file-invoice-dollar"></i>
                    <span>Invoices</span>
                </a>
                <?php } ?>
                <?php } ?>
            </div>
            <?php if ((int) Session::get('global_admin') === 1 && Session::get('user_type') !== 'portal' && empty($this->preview_client)) { ?>
            <div class="shell__group">
                <p class="shell__group-label">Global Admin</p>
                <a class="shell__link<?php echo ($this->controller == 'admin' && $this->method == 'users') ? ' is-active' : ''; ?>" href="/admin/users">
                    <i class="fa-thin fa-users"></i>
                    <span>User Accounts</span>
                </a>
                <a class="shell__link<?php echo $this->controller == 'frameworks' ? ' is-active' : ''; ?>" href="/frameworks">
                    <i class="fa-thin fa-books"></i>
                    <span>Frameworks</span>
                </a>
                <a class="shell__link<?php echo ($this->controller == 'admin' && $this->method == 'financials') ? ' is-active' : ''; ?>" href="/admin/financials">
                    <i class="fa-thin fa-chart-line"></i>
                    <span>Financials</span>
                </a>
                <a class="shell__link<?php echo ($this->controller == 'admin' && $this->method == 'leads') ? ' is-active' : ''; ?>" href="/admin/leads">
                    <i class="fa-thin fa-inbox"></i>
                    <span>Leads</span>
                </a>
            </div>
            <?php } ?>
        </nav>
    </aside>
    <div class="shell__backdrop" id="nav_backdrop"></div>
    <div class="shell__main">
        <header class="shell__topbar">
            <button type="button" class="shell__nav-toggle" id="nav_toggle" aria-label="Toggle navigation">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true"><path d="M3 6h18M3 12h18M3 18h18"></path></svg>
            </button>
            <?php echo Crumbs::html($this); ?>
            <div class="shell__topbar-spacer"></div>
            <?php if (AiAssistant::configured() && !TrainingAccess::is_learner_role()) { ?>
            <button type="button" class="shell__assist-toggle" id="assist_toggle" aria-label="Show or hide the assistant">
                <i class="fa-regular fa-sparkles"></i>
                <span>Assistant</span>
            </button>
            <?php } ?>
            <div class="shell__user dropdown">
                <button type="button" class="shell__user-btn" data-bs-toggle="dropdown" aria-expanded="false">
                    <span class="shell__avatar"><?php echo htmlspecialchars(strtoupper(substr(Session::get('first_name'), 0, 1) . substr(Session::get('last_name'), 0, 1)), ENT_QUOTES, 'UTF-8'); ?></span>
                    <span class="shell__user-name"><?php echo htmlspecialchars(Session::get('first_name') . ' ' . Session::get('last_name'), ENT_QUOTES, 'UTF-8'); ?></span>
                    <svg class="shell__caret" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"></path></svg>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shell__user-menu">
                    <li>
                        <a class="dropdown-item" href="/profile">
                            <i class="fa-thin fa-user"></i>
                            <span>My Profile</span>
                        </a>
                    </li>
                    <?php if (Session::get('user_type') !== 'portal') { ?>
                    <?php if ((int) Session::get('role_id') === 1) { ?>
                    <li>
                        <a class="dropdown-item" href="/settings/users">
                            <i class="fa-thin fa-users"></i>
                            <span>Users</span>
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item" href="/subscription">
                            <i class="fa-thin fa-rotate"></i>
                            <span>Subscription</span>
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item" href="/settings">
                            <i class="fa-thin fa-gear"></i>
                            <span>Settings</span>
                        </a>
                    </li>
                    <?php } ?>
                    <li><hr class="dropdown-divider"></li>
                    <?php } ?>
                    <li>
                        <button type="button" class="dropdown-item shell__menu-danger" id="logout">
                            <i class="fa-thin fa-right-from-bracket"></i>
                            <span>Logout</span>
                        </button>
                    </li>
                </ul>
            </div>
        </header>
        <main class="shell__workspace">
            <?php if ((int) Session::get('impersonator_id') > 0) { ?>
            <div class="preview-bar" role="status">
                <i class="fa-regular fa-user-secret" aria-hidden="true"></i>
                <span class="preview-bar__text">Signed in as <strong><?php echo htmlspecialchars(Session::get('first_name') . ' ' . Session::get('last_name'), ENT_QUOTES, 'UTF-8'); ?></strong>. Changes save to their account.</span>
                <button type="button" class="btn btn--secondary btn--sm preview-bar__exit" id="end_impersonation">Return to My Account</button>
            </div>
            <?php } ?>
            <?php if (!empty($this->preview_client)) { ?>
            <div class="preview-bar" role="status">
                <i class="fa-regular fa-eye" aria-hidden="true"></i>
                <span class="preview-bar__text">Viewing <strong><?php echo htmlspecialchars(html_entity_decode($this->preview_client['company_name'], ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8'); ?></strong>'s portal. Changes are switched off.</span>
                <a class="btn btn--secondary btn--sm preview-bar__exit" href="/portal/exit">Exit Preview</a>
            </div>
            <?php } ?>
