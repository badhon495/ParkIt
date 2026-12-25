<?php

namespace App\Http\Controllers;

abstract class Controller
{
    /** The id typed into a search box, or 0, which matches nothing. */
    protected function searchedId(mixed $value): int
    {
        return (int) filter_var($value, FILTER_VALIDATE_INT);
    }
}
