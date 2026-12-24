# S-113: Constants of a class behind a guard

**Dropped on 2026-12-23.** This card was about when `ClassName::NAME` counts as known although a guard, such as `if (! class_exists('I'))`, stands around the class. Since the owner's decision of that day no constant is known: [S-103](S-103-php-string-extractor.md) reports every `X::NAME` that can be the icon of a call as dynamic, so there is nothing left to decide here. The number is not used again.

## Scope

None.

## Acceptance criteria

None.

## Tests

None. `PhpIconCallsTest` checks in S-103 that constants are dynamic.

## Dependencies

S-103.

## Open questions

None.
