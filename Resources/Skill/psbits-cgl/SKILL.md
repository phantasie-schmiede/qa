---
name: psbits-cgl
description: PSBits Code Generation Language (CGL) - the house code style every PSBits extension follows. Use when writing or reviewing PHP code, docblocks, array keys, XLIFF files or class structure in a PSBits extension, or when resolving a lint or fix report.
---

# PSBits CGL (Code Generation Language)

The CGL is the shared code style of all PSBits extensions. Every rule is
either enforced by the `psbits/qa` tooling (the repo's `lint:all` /
`fix:all`) or is an AI-side convention: follow it when generating code,
but do not install tooling for it. How the tooling actually works (the
fix:all order, the throws-fix full matrix, the PERFORMANCE_FUNCTIONS
list) is in `TOOLING.md` in this skill.

## The rules

### 1. Multi-line comments are one `/* ... */` block

Consecutive whole-line `//` or `#` comments are a single block comment;
a single standalone `//` line and a trailing comment after code stay as
they are.
Tooling: `PSBits/block_comments` (php-cs-fixer).

### 2. No empty comments

No empty docblocks, no empty block comments, no bare `//` or `#` lines
- including the empty shells `no_superfluous_phpdoc_tags` leaves behind
when it drops the only tags of a docblock (see 4): the shell goes with
the tags. The blank lines inside a block comment or docblock follow the
star style: a line that carries nothing but whitespace is dropped, and
runs of consecutive blank star lines are reduced to a single blank line
(the surviving line keeps the form of the first line of the run).
Tooling: `PSBits/empty_comments` (php-cs-fixer).

### 3. `@throws` documents every supported core major

- The `@throws` list of a method or function is the **union** of the
  exceptions that can escape it on all supported TYPO3 core majors
  (v13.4 and v14.3): a missing line is an error, a surplus line is
  tolerated. Document the most specific class that is thrown -
  documenting a parent class to cover a child is no substitute for the
  child's own line.
- A line that only one major sees carries a trailing marker comment
  `// t3:13` or `// t3:14`; lines seen by every major are unmarked.
  The marker is documentation, not code: the CS-Fixer keeps it, and the
  `psbits.throwsThrowable` PHPStan rule reads it - a class the installed
  core does not provide is valid only on a line marked for the other
  major (the rule replaces PHPStan's built-in `throws.notThrowable`
  check, which sees the installed core only).
- One `@throws` **per line**, sorted case-insensitively, no duplicates,
  no descriptions, always by **short name** with a `use` statement (see
  8).
- If nothing is thrown on any supported major, there is **no
  `@throws` at all** - and therefore (see 4) often no docblock at all.
- Abstract and interface methods have no body; their `@throws` is a
  contract and is not checked.
- Tooling: the `psbits.throwsDocblock` PHPStan rule (shared baseline,
  `exceptions.implicitThrows: false`) reports every missing line; the
  marker-aware `psbits.throwsThrowable` rule validates the `@throws`
  types; `composer fix:throws` rewrites the docblocks against the full
  major matrix (see `TOOLING.md`).

### 4. `@param` / `@return` only carry what the type hints cannot

A docblock tag that only repeats the native parameter or return type is
removed; keep the tag when it adds information (descriptions, generics).
Tooling: `no_superfluous_phpdoc_tags` (php-cs-fixer).

### 5. Alphabetical order

- **Method parameters** (AI-side only - no tool reorders method
  parameters, that would be a breaking change): required parameters
  first, then optional; within each group the names are sorted
  case-insensitively.
- **Array keys**: in every array literal whose keys are string
  literals, the keys are sorted case-insensitively. Tooling:
  `PSBits/alphabetical_array_keys` (php-cs-fixer, risky because insertion
  order is observable). Arrays with dynamic keys or side-effect-carrying
  values (property reads, calls) are left alone by the tooling - do not
  reorder them by hand either; escaped and integer-like string keys and
  duplicates are skipped. Two per-array exceptions are declared with a
  directive comment between the opening bracket and the first item (the
  directive applies to the marked array only, nested arrays keep the
  default):

  - `// PSBits/alphabetical_array_keys=off` - the item order is part of
    the semantics (e.g. sorting configurations); the reason may follow
    the directive on the same line.
  - `// PSBits/alphabetical_array_keys=values` - the items are sorted by
    their values instead of the keys: keys may then be string or integer
    literals, every value must be a statically evaluable literal
    (numbers, strings, true, false, null, nested literal arrays), the
    order is the natural value order (null, false, true, numbers,
    strings, arrays; strings case-insensitive) and equal values fall
    back to the key order. Escaped strings and numeric spellings other
    than plain decimal literals are skipped rather than evaluated.
- **JSON keys**: same order as array keys (JSON that lives in PHP files
  is an array; in standalone `.json` files apply the rule when writing)
  - with two tool-managed exceptions: `composer.json` follows the
    canonical key order of `ergebnis/composer-normalize`
    (`lint:composer` / `fix:composer`), and `package.json` carries the
    Prettier format (2-space indentation, the key order as generated).
- **XLIFF `trans-unit` and `group` ids**: within each `<body>` the
  `<trans-unit>` and `<group>` elements are sorted by their `id`
  attribute (case-insensitive, numbers compared naturally); the
  `<trans-unit>` elements inside a `<group>` are sorted the same
  way (groups may be nested). Tooling: `composer lint:xlf` /
  `composer fix:xlf`; the check is part of `lint:all`.

### 6. Constants are always typed

Class constants carry a type declaration when the value reveals it
unambiguously: scalar literals (int, float, string, bool, null) and
array literals; a statement with several constants is typed only when
they all share the type.
Tooling: `PSBits/typed_constant` (php-cs-fixer).

### 7. Global functions use `use function` imports

Global-namespace functions are imported with a `use function` statement
and called by their short name; a call with a leading backslash
(`\count(...)`) does not occur anywhere in PSBits code.

- The fixer converts every backslash-prefixed call of a global function
  into the import + short name. It also adds the import for unqualified
  calls of the performance-relevant set (maintained as
  `PERFORMANCE_FUNCTIONS` in the fixer - see `TOOLING.md`). Every other
  unqualified call stays as it is: the house style does not import
  every global function.
- It leaves a call untouched when the file's namespace declares a
  local function of the same name or the name is already
  function-imported (importing the global one would be a compile
  error); resolve such a spot by hand.
- Tooling: `PSBits/function_imports` (php-cs-fixer).

### 8. Always use imports - and how to resolve a conflict

- Classes, functions and constants are referenced by short name with a
  `use` statement; no `\Vendor\Package\Class` inline. This holds for
  exception classes in `@throws` docblocks too - even global-namespace
  ones (`use JsonException;`) - and for global functions (see 7). A
  global class is imported as well (`use Throwable;`), so a leading
  backslash (`catch (\Throwable $e)`) does not occur either.
- **Name conflict (AI-side only, no fixer/linter)**: when two different
  classes share a short name, import the **longer** FQN plain and give
  the **shorter** FQN a descriptive alias:

  ```php
  use PSBits\Storyteller\Domain\Model\Story;
  use TYPO3\CMS\Core\Domain\Model\Story as CoreStory;
  ```

  (Both conflict states are stable fixed points of the tooling, so
  `lint:php` never fights the alias - keep it for readability.)
- Tooling: `fully_qualified_strict_types` (`import_symbols: true`) for
  namespaced classes, `global_namespace_import` (`import_classes: true`)
  for global-namespace classes, plus `no_unused_imports` and
  `ordered_imports` (alpha; class, function, const groups).

### 9. Class element order

Members are ordered by visibility and staticness, names sorted
case-insensitively within each group: `public static`, `protected
static`, `private static`, `public`, `protected`, `private` methods
(`use` trait imports, `case` blocks, constants, properties and the
constructor follow the same principle ahead of the methods - see the
`ordered_class_elements` configuration in the shared fixer config).
Tooling: `ordered_class_elements` plus `PSBits/class_block_separation`
(one blank line between methods, meta separation for constants/
properties).

### 10. String concatenation has a space around the dot

A concatenation is written with exactly one space on each side of the
concatenation operator: `$label = 'count: ' . count($ids);`
Tooling: `concat_space` (php-cs-fixer).

### 11. Class docblocks carry no boilerplate

The docblock of a class-like declaration carries only what the code
itself does not show: the declaration name - plain or as a `Class
Name`, `Enum Name`, `Interface Name` or `Trait Name` line - and every
`@package` tag are dropped; a docblock that holds nothing else
disappears together with its line, while a docblock with valuable
content (a real description, other tags like `@extends`) keeps that
content and loses only the boilerplate.
Tooling: `PSBits/class_phpdoc_cleanup` (php-cs-fixer).

### 12. Always use `JSON_THROW_ON_ERROR` with `json_decode` / `json_encode`

`json_decode` and `json_encode` are called with the `JSON_THROW_ON_ERROR`
flag, so a malformed payload or an unencodable value fails with a
`JsonException` instead of a silent `false`:

- The flag is the last argument (`flags`) for `json_encode` and the
  fourth argument (`flags`) for `json_decode`; the other arguments
  (assoc, depth) stay as they are.
- A call with the flag can throw `JsonException` - declare it with
  `@throws JsonException` (see 3) and import it with
  `use JsonException;` (see 8).
- AI-side only - no fixer or PHPStan rule enforces the flag.

### 13. Method docblocks are description, blank line, sorted tags

The docblock of a method or function carries the description first,
then one blank star line, then the tags as one block without blank
lines in between: sorted by tag name - `@todo` first, then alphabetical,
a `phpstan-`/`psalm-` variant directly after its base tag (the full list
is the `phpdoc_order` configuration in `src/Quality/CsFixerFactory.php`)
- the `@param` lines keep their parameter order, the `@throws` lines
keep their name-sorted order (see 3), and the multiple `@method`,
`@property`, `@property-read`, `@property-write` and `@mixin` lines are
sorted by their value. No blank star line stands directly after the
opening `/**` or directly before the closing `*/`, the opening `/**`
line carries no content - a tag or description glued to it is lifted
onto its own star line - and a description line never starts with `@`
(the tooling would parse it as a tag).
Tooling: `composer fix:throws` rewrites the docblocks to this layout;
`phpdoc_order`, `phpdoc_order_by_value` and `phpdoc_separation`
(php-cs-fixer) enforce it; `PSBits/docblock_opening` lifts content off
the opening line; `PSBits/empty_comments` drops stray blank star lines
and the empty shells they leave behind.

### 14. Comments are complete English sentences

Prose in comments and docblock descriptions is written in complete
sentences with correct spelling and grammar, in English: the first letter
is capitalized and the sentence carries its end punctuation (`.` by
default, `!` or `?` where the content calls for it). Markers and
directives that are not prose stay as they are - the `// t3:13` /
`// t3:14` core-major markers, the `// PSBits/...` directive comments,
single-word notes like `// deprecated`.
AI-side only - no tool enforces comment grammar.

### 15. One blank line around block control structures

A block control structure - `if` (with its `elseif` / `else` arms),
`do`, `while`, `for`, `foreach`, `switch`, `case`, `default` and `try`
(with its `catch` / `finally` blocks) - stands apart from the statements
around it: exactly one blank line before it and exactly one blank line
after it, except at the edges of its scope (the first statement of a
method, constructor or block needs no blank line before, the last one
none after). The arms of one structure stay together - no blank line
between `if` / `elseif` / `else` or between `try` / `catch` / `finally`
- and inside a `switch` each `case` / `default` block is separated from
the next by exactly one blank line, including after a closing jump
statement (`break`, `continue`, `return`). Standalone comment lines keep
their position; the blank line counts the lines between the structures,
not the comments.
Tooling: PHP_CodeSniffer with the
`SlevomatCodingStandard.ControlStructures.BlockControlStructureSpacing`
rule (shared ruleset `Resources/Quality/phpcs.xml`, repository shim
`Build/Quality/.phpcs.xml.dist`) behind `composer lint:php` / `fix:php`;
inside `fix:php` the PHP_CodeSniffer autofix runs before the
PHP-CS-Fixer run, which adjusts the blank lines only (see `TOOLING.md`
for the tool ownership).

### 16. XML and XLIFF are formatted by Prettier

Every `*.xml` and `*.xlf` file in the Prettier scope (`Classes`,
`Configuration`, `Resources`, `Tests`) is formatted by Prettier with the
XML plugin: one tag per line, one attribute per line when an element
carries several of them (a single attribute stays inline), the attributes
sorted by key, and 4-space indentation - compact one-line writings and
tab indentation are normalised away. The same run formats the html
templates of the scope.

- The markup is normalised around the text, never the text itself: the
  whitespace of the XLIFF text nodes is sensitive
  (`xmlWhitespaceSensitivity: "preserve"`), leading and trailing spaces
  and line breaks inside `<source>` and `<target>` survive a fix run
  unchanged, and the blank lines between items are kept (the xlf sorter
  carries them along, see 5).
- An element whose content is pure whitespace collapses to an empty
  element (`<source> </source>` becomes `<source />`) - a whitespace-only
  translation does not survive the formatter.
- Tooling: `lint:htmlxml` / `fix:htmlxml` (the shared Prettier runner -
  see `TOOLING.md`).

### 17. Arrays with two or more items span several lines

A short array literal with two or more items is written across several
lines: one item per line, indented one level below the line carrying the
opening bracket, each item with a trailing comma, and the closing bracket
on a line of its own at the opening bracket's indent:

```php
foreach ([
    'tx_news_domain_model_news',
    'tx_calendarize_domain_model_event',
] as $table) {
}
```

Arrays with zero or one item stay inline (`[]`, `['only']`). An array
that already spans several lines keeps its layout - the indentation and
the trailing comma are normalised by `array_indentation` and
`trailing_comma_in_multiline`. Arrays nested inside a PHP attribute
(`#[...]`) stay inline, and a function call whose argument array is
split keeps the call itself compact (the call is not wrapped around the
array).
- Tooling: `PSBits/multiline_arrays` (php-cs-fixer). The items are
  carried over token for token, so nested arrays, comments inside an item
  and multi-line values keep their content; an array carrying a comment
  is skipped rather than risk dropping it.
