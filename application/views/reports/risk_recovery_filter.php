<div class="main-content"><div class="page-header"><h2>Risk Recoveries</h2></div>
<div class="card"><div class="card-body">
<p>Recoveries received after write-off, including full and partial recoveries. The report shows each asset, the amount written off, the amount recovered and the outstanding balance.</p>
<?php $this->load->helper('form'); echo form_open('reports/generate_risk_recovery_report'); ?>
<div class="row"><div class="col-md-4 form-group"><label>Branch</label><select name="branch" class="form-control"><option value="">All branches</option>
<?php foreach($branches as $branch): ?><option value="<?php echo (int)$branch->id; ?>"><?php echo htmlspecialchars($branch->BranchName,ENT_QUOTES,'UTF-8'); ?></option><?php endforeach; ?></select></div>
<div class="col-md-4 form-group"><label>Risk Officer</label><select name="officer" class="form-control"><option value="">All risk officers</option>
<?php foreach($employees as $employee): ?><option value="<?php echo (int)$employee->id; ?>"><?php echo htmlspecialchars(trim($employee->Firstname.' '.$employee->Lastname),ENT_QUOTES,'UTF-8'); ?></option><?php endforeach; ?></select></div>
<div class="col-md-4 form-group"><label>Recovery Status</label><select name="recovery_status" class="form-control"><option value="all">All written-off assets</option><option value="partial">Partially recovered</option><option value="full">Fully recovered</option><option value="none">No recovery</option></select></div></div>
<button type="submit" class="btn btn-primary">Generate Report</button> <a href="<?php echo site_url('report'); ?>" class="btn btn-default">Generated Reports</a>
<?php echo form_close(); ?></div></div></div>
