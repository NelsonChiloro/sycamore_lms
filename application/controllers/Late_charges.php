<?php
defined('BASEPATH') OR exit('No direct script access allowed');
/** Retired endpoints cannot restart accrual, including calls from old cron jobs. */
class Late_charges extends CI_Controller {
    public function _remap($method,$params=array()) {
        $this->output->set_status_header(410)->set_content_type('application/json')
            ->set_output(json_encode(array('success'=>false,'message'=>'Late-charge calculation has been removed. Disable the old cron job.')));
    }
}
