<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Sign in</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="/css/site.css?v=<?php echo (int) @filemtime(Main::app_path().'/public/css/site.css'); ?>">
<script src="https://kit.fontawesome.com/5ec0dddd80.js" crossorigin="anonymous"></script>
</head>
<body class="lurepage">
<main class="lure">
    <div class="lure__card">
        <div class="lure__brand"><i class="fa-solid fa-circle-user" aria-hidden="true"></i></div>
        <h1 class="lure__title">Sign in to continue</h1>
        <p class="lure__text">Your session has ended. Confirm your account to keep going.</p>
        <div class="lure__field">
            <label for="lure_email">Email</label>
            <input type="email" id="lure_email" class="form-control" autocomplete="off" placeholder="you@company.com">
        </div>
        <div class="lure__field">
            <label for="lure_pass">Password</label>
            <input type="password" id="lure_pass" class="form-control" autocomplete="off">
        </div>
        <a class="btn btn--primary lure__submit" href="/training/phishenter/token/<?php echo htmlspecialchars((string) $this->token, ENT_QUOTES, 'UTF-8'); ?>">Sign In</a>
        <p class="lure__help">Can't sign in? Contact your administrator.</p>
    </div>
</main>
</body>
</html>
