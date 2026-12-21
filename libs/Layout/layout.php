<?php
    if ($this->protected == 1 && Session::get('user_id') == 0) {
        $this->login_form();
    } else {
        if (Session::get('reset_pw') == 1 && (int) Session::get('impersonator_id') <= 0) {
            $this->force_reset_form();
        } else {
            $this->site_header();
            $this->content();
            $this->site_footer();
        }
    }
?>
