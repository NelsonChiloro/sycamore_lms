<?php defined('BASEPATH') OR exit('No direct script access allowed');

/** Move Sunday installments to Monday without moving the base schedule anchor. */
function loan_repayment_business_date($date, $product_name)
{
    if (preg_match('/^(Mizu|Tsinde|Government)/i', trim((string)$product_name))) {
        return $date;
    }
    $day = new DateTimeImmutable($date);
    $weekday = (int)$day->format('N');
    return $weekday === 7 ? $day->modify('+1 day')->format('Y-m-d') : $date;
}
