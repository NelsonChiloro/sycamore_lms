<?php
defined('BASEPATH') OR exit('No direct script access allowed');
class Retire_late_charges extends CI_Controller {
    public function run($mode='preview',$archive_path='') {
        if(PHP_SAPI!=='cli'){show_404();return;}
        // CI splits URI arguments on slashes; retain the original absolute path.
        if(isset($_SERVER['argv'][4]))$archive_path=$_SERVER['argv'][4];
        if(!in_array($mode,array('preview','apply'),true))throw new RuntimeException('Use preview or apply.');
        $this->load->model('Retire_late_charges_model');
        try {echo json_encode($this->Retire_late_charges_model->run($mode==='apply',$archive_path),JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;}
        catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
    }
}
