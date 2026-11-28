<?php

namespace App\Tenancy;

use App\Models\Operator;

/** Holds the operator (tenant) for the current request, if there is one. */
class CurrentOperator
{
    private ?Operator $operator = null;

    public function set(?Operator $operator): void
    {
        $this->operator = $operator;
    }

    public function get(): ?Operator
    {
        return $this->operator;
    }

    public function id(): ?int
    {
        return $this->operator?->id;
    }

    public function has(): bool
    {
        return $this->operator !== null;
    }
}
