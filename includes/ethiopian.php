<?php
/**
 * Ethiopian (Ge'ez) calendar helpers.
 * Converts between Gregorian and Ethiopian dates using Julian Day Numbers.
 */
const ETH_EPOCH = 1723856;
const ETH_MONTHS = [1=>'Meskerem',2=>'Tikimt',3=>'Hidar',4=>'Tahsas',5=>'Tir',6=>'Yekatit',
    7=>'Megabit',8=>'Miyazya',9=>'Ginbot',10=>'Sene',11=>'Hamle',12=>'Nehase',13=>'Pagume'];
const ETH_MONTHS_AM = [1=>'መስከረም',2=>'ጥቅምት',3=>'ኅዳር',4=>'ታኅሣሥ',5=>'ጥር',6=>'የካቲት',
    7=>'መጋቢት',8=>'ሚያዝያ',9=>'ግንቦት',10=>'ሰኔ',11=>'ሐምሌ',12=>'ነሐሴ',13=>'ጳጉሜ'];

function greg_to_jdn(int $y, int $m, int $d): int {
    $a = intdiv(14 - $m, 12); $yy = $y + 4800 - $a; $mm = $m + 12 * $a - 3;
    return $d + intdiv(153 * $mm + 2, 5) + 365 * $yy + intdiv($yy, 4) - intdiv($yy, 100) + intdiv($yy, 400) - 32045;
}
function jdn_to_greg(int $jdn): array {
    $a = $jdn + 32044; $b = intdiv(4 * $a + 3, 146097); $c = $a - intdiv(146097 * $b, 4);
    $d = intdiv(4 * $c + 3, 1461); $e = $c - intdiv(1461 * $d, 4); $m = intdiv(5 * $e + 2, 153);
    return [100 * $b + $d - 4800 + intdiv($m, 10), $m + 3 - 12 * intdiv($m, 10), $e - intdiv(153 * $m + 2, 5) + 1];
}
function eth_to_jdn(int $y, int $m, int $d): int {
    return ETH_EPOCH + 365 + 365 * ($y - 1) + intdiv($y, 4) + 30 * $m + $d - 31;
}
function jdn_to_eth(int $jdn): array {
    $r = ($jdn - ETH_EPOCH) % 1461;
    $n = ($r % 365) + 365 * intdiv($r, 1460);
    $y = 4 * intdiv($jdn - ETH_EPOCH, 1461) + intdiv($r, 365) - intdiv($r, 1460);
    return [$y, intdiv($n, 30) + 1, ($n % 30) + 1];
}
/** 'Y-m-d' Gregorian -> [year, month, day] Ethiopian */
function to_eth(string $date): array {
    [$y, $m, $d] = array_map('intval', explode('-', substr($date, 0, 10)));
    return jdn_to_eth(greg_to_jdn($y, $m, $d));
}
/** Ethiopian -> 'Y-m-d' Gregorian */
function from_eth(int $y, int $m, int $d): string {
    [$gy, $gm, $gd] = jdn_to_greg(eth_to_jdn($y, $m, $d));
    return sprintf('%04d-%02d-%02d', $gy, $gm, $gd);
}
function eth_month_name(int $m, bool $amharic = false): string {
    return $amharic ? ETH_MONTHS_AM[$m] : ETH_MONTHS[$m];
}
/** "Tahsas 5, 2019" */
function eth_date_label(?string $date): string {
    if (!$date) return '';
    [$y, $m, $d] = to_eth($date);
    return ETH_MONTHS[$m] . " $d, $y";
}
/** Next rent month (skips Pagume, which is not billed) */
function eth_next_month(int $y, int $m): array {
    $m++;
    if ($m > 12) { $m = 1; $y++; }
    return [$y, $m];
}
