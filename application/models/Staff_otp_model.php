<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Staff_otp_model extends CI_Model
{
    public function ready() { return $this->db->table_exists('staff_login_otp') && $this->db->table_exists('staff_login_otp_accounts'); }

    private function lock_account($employee)
    {
        // Dedicated InnoDB row: works even when legacy user_access is MyISAM.
        return $this->db->query('INSERT IGNORE INTO staff_login_otp_accounts (employee_id) VALUES (?)', array($employee)) !== false
            && $this->db->query('SELECT employee_id FROM staff_login_otp_accounts WHERE employee_id = ? FOR UPDATE', array($employee)) !== false;
    }

    public function issue($employee, $channel, $code, $challenge)
    {
        // Serialize requests for an employee, including requests from other browsers.
        $this->db->trans_begin();
        if (!$this->lock_account($employee)) { $this->db->trans_rollback(); return false; }
        $recent = $this->db->where('employee_id', $employee)->where('created_at >=', date('Y-m-d H:i:s', time()-900))->get('staff_login_otp')->result();
        $attempts = 0;
        foreach ($recent as $row) { $attempts += (int)$row->attempts; }
        if (count($recent) >= 5 || $attempts >= 10 || (!empty($recent) && max(array_map(function($row) { return strtotime($row->created_at); }, $recent)) > time()-60)) {
            $this->db->trans_rollback();
            return false;
        }
        $this->db->where('employee_id', $employee)->where('used_at IS NULL', null, false)->update('staff_login_otp', array('used_at' => date('Y-m-d H:i:s')));
        $ok = $this->db->insert('staff_login_otp', array('employee_id' => $employee, 'channel' => $channel,
            'challenge_hash' => hash('sha256', $challenge), 'code_hash' => password_hash($code, PASSWORD_DEFAULT),
            'created_at' => date('Y-m-d H:i:s'), 'expires_at' => date('Y-m-d H:i:s', time()+600)));
        if (!$ok || $this->db->trans_status() === false) { $this->db->trans_rollback(); return false; }
        $this->db->trans_commit();
        return true;
    }

    public function invalidate($challenge)
    {
        $this->db->where('challenge_hash', hash('sha256', $challenge))->update('staff_login_otp', array('used_at' => date('Y-m-d H:i:s')));
    }

    public function verify($employee, $challenge, $code)
    {
        $this->db->trans_begin();
        if (!$this->lock_account($employee)) { $this->db->trans_rollback(); return false; }
        $row = $this->db->query('SELECT * FROM staff_login_otp WHERE employee_id = ? AND challenge_hash = ? FOR UPDATE', array($employee, hash('sha256', $challenge)))->row();
        $recent = $this->db->select_sum('attempts', 'total')->where('employee_id', $employee)->where('created_at >=', date('Y-m-d H:i:s', time()-900))->get('staff_login_otp')->row();
        if (!$row || $row->used_at !== null || strtotime($row->expires_at) <= time() || $row->attempts >= 5 || (int)$recent->total >= 10) {
            $this->db->trans_rollback(); return false;
        }
        $valid = preg_match('/^[0-9]{6}$/', $code) && password_verify($code, $row->code_hash);
        $update = array('attempts' => (int)$row->attempts+1);
        if ($valid || $update['attempts'] >= 5) { $update['used_at'] = date('Y-m-d H:i:s'); }
        $this->db->where('id', $row->id)->update('staff_login_otp', $update);
        if ($this->db->trans_status() === false) { $this->db->trans_rollback(); return false; }
        $this->db->trans_commit();
        return (bool)$valid;
    }
}
