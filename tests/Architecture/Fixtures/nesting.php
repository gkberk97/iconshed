<?php

declare(strict_types=1);

// Each construct is the third level here, and the limit is two.
function eachConstructCounts(array $a): void
{
    if ($a) { if ($a) {
        if ($a) {}
        for (;;) {}
        foreach ($a as $b) {}
        while ($a) {}
        do {} while ($a);
        switch ($a) {}
        try {} finally {}
    } }
}

// Each construct is the first of three levels here.
function eachConstructContains(array $a): void
{
    for (;;) { if ($a) { if ($a) {} } }
    foreach ($a as $b) { if ($a) { if ($a) {} } }
    do { if ($a) { if ($a) {} } } while ($a);
    switch ($a) { case 1: if ($a) { if ($a) {} } }
}

if ($argc) { if ($argc) {
    if ($argc) {}
} }
