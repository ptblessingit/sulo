<?php

namespace App\Domain\Publication\Exceptions;

/** Kelas harga yang sudah dikunci tidak bisa diubah sebelum kuncinya dibuka. */
class PriceClassLockedException extends InvalidCongregationPriceClassAssignmentException {}
