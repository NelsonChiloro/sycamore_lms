<?php
// This test needs no database.
define('BASEPATH', __DIR__);
class CI_Model {}
require __DIR__.'/../application/models/Loan_model.php';
function expect_date($date,$name,$expected) {
    $actual=loan_repayment_business_date($date,$name);
    if($actual!==$expected)throw new RuntimeException("$name: $date returned $actual, expected $expected");
}
foreach(array('Masamba','Nthambi','Zitsamba','Group Zitsamba','Zipatso') as $name) {
    expect_date('2026-11-28',$name,'2026-11-28');
    expect_date('2026-11-29',$name,'2026-11-30');
    expect_date('2026-11-30',$name,'2026-11-30');
    expect_date('2026-01-31',$name,'2026-01-31');
    expect_date('2026-05-31',$name,'2026-06-01');
}
foreach(array('Mizu','Mizu 2',' mIZuBT','Tsinde','Tsinde Special','Government Payroll Loans') as $name) {
    expect_date('2026-11-28',$name,'2026-11-28');
    expect_date('2026-11-29',$name,'2026-11-29');
}
$model=(new ReflectionClass('Loan_model'))->newInstanceWithoutConstructor();
$anchor=new ReflectionMethod($model,'build_group_zitsamba_monthly_schedule_date');
$datePolicy=new ReflectionMethod($model,'repayment_business_date');
foreach(array(1=>'2026-01-31',2=>'2026-02-28',3=>'2026-03-31') as $n=>$expected) {
    $raw=$anchor->invoke($model,'2025-12-31',$n);
    $actual=$datePolicy->invoke($model,$raw,(object)array('product_name'=>'Zipatso'));
    if($actual!==$expected)throw new RuntimeException('Monthly anchor drift: '.$actual);
}
echo "PASS: Sunday-only rolls, Saturdays retained, exempt prefixes, month crossing and unchanged monthly anchor.\n";

$biweekly=new ReflectionMethod($model,'build_zitsamba_biweekly_schedule_date');
if($biweekly->invoke($model,'2026-11-14',1)!=='2026-11-28')throw new RuntimeException('Biweekly Saturday moved');
if($biweekly->invoke($model,'2026-11-15',1)!=='2026-11-30')throw new RuntimeException('Biweekly Sunday did not move');
$promotion=new ReflectionMethod($model,'build_masamba_promotion_schedule_date');
if($promotion->invoke($model,'2026-10-28',1)!=='2026-11-28')throw new RuntimeException('Masamba Saturday moved');
if($promotion->invoke($model,'2026-10-29',1)!=='2026-11-30')throw new RuntimeException('Masamba Sunday did not move');
echo "PASS: Masamba and Zitsamba date builders follow Sunday-only rule.\n";