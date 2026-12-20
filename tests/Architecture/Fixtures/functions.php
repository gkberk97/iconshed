<?php

declare(strict_types=1);

function bodyAtLimit(): void
{
    echo 1;
    echo 2;
    echo 3;
    echo 4;
    echo 5;
}

// A body one line too long.
function bodyOverLimit(): void
{
    echo 1;
    echo 2;
    echo 3;
    echo 4;
    echo 5;
    echo 6;
}

fn (int $a, int $b, int $c): int => $a;

function nestedTooDeep(bool $a): void
{
    if ($a) {
        while ($a) {
            if ($a) {
                echo 1;
}}}}

function elseIfIsNotDeeper(int $a): void
{
    if ($a === 1) {
        if ($a) {}
    } elseif ($a === 2) {
        if ($a) {} elseif ($a === 4) {}
    } else {}
}

function closureStartsAgain(bool $a): void
{
    if ($a) { while ($a) {
        $b = function () use ($a) { if ($a) { while ($a) {} } };
    }}
}

function elseBranchCounts(bool $a): void
{
    if ($a) {} else { while ($a) {
            try { echo 1; } finally { echo 2; }
    }}
}

function parametersAtLimit(int $a, int $b): void {}

function commentsCount(): void
{
    // 1
    // 2
    // 3
    // 4
    // 5
    echo 6;
}
