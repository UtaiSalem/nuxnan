<?php

namespace App\Traits;

// Required only by the isolated upload regression test, never autoloaded.
// PHP resolves the trait's unqualified time() here before the global function.
function time(): int
{
    return \Carbon\Carbon::now()->getTimestamp();
}
