<?php $is_ifrs=$classification_mode==='IFRS9_STAGE3_CLASSIFICATION'; ?>
<div class="main-content">
    <div class="page-header"><h2 class="header-title"><?php echo htmlspecialchars($classification_title,ENT_QUOTES,'UTF-8'); ?></h2></div>
    <div class="card"><div class="card-body">
        <div class="alert alert-info">
            <?php if($is_ifrs): ?>
            <p>Classifies loans 90+ days in arrears on unpaid principal plus accrued interest, admin fees and loan cover.</p>
            <ul><li>Doubtful: 90-179 days, 50% provision</li><li>Loss: 180+ days, 100% provision</li></ul>
            <p>Classification ratio = classified exposure / total filtered portfolio exposure x 100.</p>
            <?php else: ?>
            <p>RBM provision classification uses outstanding principal only. Provisioning starts at 30 days past due.</p>
            <ul><li>Standard: 0-29 days, 0%</li><li>Special Mention: 30-59 days, 20%</li><li>Substandard: 60-89 days, 50%</li><li>Doubtful: 90-179 days, 75%</li><li>Loss: 180+ days, 100%</li></ul>
            <p>Provision to Principal % = total calculated provision / total outstanding principal of all filtered loans x 100, including Standard loans.</p>
            <?php endif; ?>
            <p>Balances are current and include active disbursed loans matching the filters.</p>
        </div>
        <?php echo form_open('reports/generate_exposure_classification'); ?>
        <input type="hidden" name="classification_mode" value="<?php echo $classification_mode; ?>">
        <div class="row">
            <div class="col-md-4 form-group"><label>Branch</label><select name="branch" class="form-control select2"><option value="All">All Branches</option>
                <?php foreach($branches as $branch): ?><option value="<?php echo (int)$branch->id; ?>"><?php echo htmlspecialchars($branch->BranchName,ENT_QUOTES,'UTF-8'); ?></option><?php endforeach; ?>
            </select></div>
            <div class="col-md-4 form-group"><label>Loan Product</label><select name="product" class="form-control select2"><option value="All">All Products</option>
                <?php foreach($products as $product): ?><option value="<?php echo (int)$product->loan_product_id; ?>"><?php echo htmlspecialchars($product->product_name,ENT_QUOTES,'UTF-8'); ?></option><?php endforeach; ?>
            </select></div>
            <div class="col-md-4 form-group"><label>Loan Officer</label><select name="officer" id="report-filter-officer" class="form-control select2"><option value="All">All Officers</option>
                <?php foreach($employees as $employee): ?><option value="<?php echo (int)$employee->id; ?>"><?php echo htmlspecialchars($employee->Firstname.' '.$employee->Lastname,ENT_QUOTES,'UTF-8'); ?></option><?php endforeach; ?>
            </select></div>
            <div class="col-md-4 form-group"><?php $this->load->view('reports/_relationship_supervisor_filter'); ?></div>
        </div>
        <button class="btn btn-primary" type="submit">Generate Report</button>
        <a class="btn btn-default" href="<?php echo site_url('report'); ?>">Generated Reports</a>
        <?php echo form_close(); ?>
    </div></div>
</div>
