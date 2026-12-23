<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>This was a phishing test | <?php echo htmlspecialchars(html_entity_decode((string) $this->firm_name, ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8'); ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="/css/site.css?v=<?php echo (int) @filemtime(Main::app_path().'/public/css/site.css'); ?>">
<script src="https://kit.fontawesome.com/5ec0dddd80.js" crossorigin="anonymous"></script>
</head>
<body class="taughtpage">
<main class="taught">
    <div class="taught__card">
        <div class="taught__mark"><i class="fa-solid fa-shield-check" aria-hidden="true"></i></div>
        <h1 class="taught__title">This was a simulated phishing test</h1>
        <p class="taught__lead"><?php echo htmlspecialchars(html_entity_decode((string) $this->firm_name, ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8'); ?> sent this to help you spot real attacks. Nothing you typed was stored, and no account was affected.</p>
        <?php if (trim((string) $this->teachable_html) !== '') { ?>
        <div class="taught__body"><?php echo $this->teachable_html; ?></div>
        <?php } ?>
        <?php if ((string) $this->take_url !== '') { ?>
        <a class="btn btn--primary taught__cta" href="<?php echo htmlspecialchars((string) $this->take_url, ENT_QUOTES, 'UTF-8'); ?>">Start Your Training</a>
        <?php } ?>
    </div>
</main>
</body>
</html>
