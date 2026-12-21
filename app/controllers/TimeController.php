<?php
class TimeController extends Controller {

    public $protected = 1;

    public function __construct(){
        parent::__construct();
    }

    public function indexAction(){

        if (Session::get('user_type') !== 'staff') {
            Errors::access_denied();
            return;
        }

        $this->view->render();
    }

}
