<?php

namespace App\Services;

/** A monetary amount in an Excel report, written with two decimals. */
final readonly class ReportAmount
{
    public function __construct(public float $value) {}
}
