<?php

declare(strict_types=1);

/*
 * This file is part of PSBits QA.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace PSBits\Qa\PhpCsFixer\Fixer;

use LogicException;
use PhpCsFixer\AbstractFixer;
use PhpCsFixer\FixerDefinition\CodeSample;
use PhpCsFixer\FixerDefinition\FixerDefinition;
use PhpCsFixer\FixerDefinition\FixerDefinitionInterface;
use PhpCsFixer\Tokenizer\CT;
use PhpCsFixer\Tokenizer\Token;
use PhpCsFixer\Tokenizer\Tokens;
use SplFileInfo;
use ValueError;

use function count;
use function ltrim;
use function str_contains;
use function strlen;
use function strrpos;
use function substr;

use const T_ATTRIBUTE;
use const T_COMMENT;
use const T_CURLY_OPEN;
use const T_DOC_COMMENT;
use const T_WHITESPACE;

/**
 * Splits a single-line array literal that holds two or more items so that
 * every item sits on a line of its own and the closing bracket stands on a
 * line of its own, indented to the line that carries the opening bracket.
 *
 * Arrays with zero or one item, arrays that already span several lines and
 * arrays nested inside a PHP attribute are left untouched - the surrounding
 * rules (array_indentation, trailing_comma_in_multiline) normalise those.
 * The items are carried over token for token, so a nested array, a comment
 * inside an item or a multi-line value keeps its content; only the whitespace
 * and the commas between the items are rebuilt. Arrays that carry a comment
 * are skipped rather than risk dropping it.
 *
 * Like every php-cs-fixer fixer, this class works on the token list: the
 * source file is split into a flat, zero-indexed list of Token objects
 * (type + content), no parser tree. Array literals are found by their
 * opening bracket, which the tokenizer marks with the custom token
 * CT::T_ARRAY_BRACKET_OPEN (a plain [ could also be an index or a list);
 * findBlockEnd() jumps over any nested expression in a single call. Arrays
 * are visited left to right so a parent is split before the children nested
 * in it, and the fixer stops after each fix and rescans the list, because
 * rewriting one array shifts the indices of all tokens behind it.
 */
final class MultilineArraysFixer extends AbstractFixer
{
    public function getDefinition(): FixerDefinitionInterface
    {
        return new FixerDefinition(
            'Splits a single-line array literal with two or more items so that each item and the closing bracket are on a line of their own.',
            [
                new CodeSample(
                    "<?php\n\$a = ['tx_news_domain_model_news', 'tx_calendarize_domain_model_event'];\n",
                ),
                new CodeSample(
                    "<?php\n\$a = ['only'];\n",
                ),
            ],
        );
    }

    public function getName(): string
    {
        return 'PSBits/multiline_arrays';
    }

    /**
     * {@inheritdoc}
     *
     * Must run before MethodArgumentSpaceFixer (30) and ArrayIndentationFixer
     * (29), so the freshly split arrays are seen as multiline by the call
     * wrapping and the indentation rules within the same pass.
     */
    public function getPriority(): int
    {
        return 31;
    }

    public function isCandidate(Tokens $tokens): bool
    {
        return $tokens->isTokenKindFound(CT::T_ARRAY_BRACKET_OPEN);
    }

    public function isRisky(): bool
    {
        return false;
    }

    /**
     * Splits at most one array per round: the [open, close] pairs of the
     * other arrays are stale after a rewrite, so they are re-collected until
     * a round changes nothing.
     *
     * @throws LogicException
     * @throws ValueError
     */
    protected function applyFix(
        SplFileInfo $file,
        Tokens      $tokens,
    ): void {
        $iterations = 0;

        do {
            $fixed           = false;
            $attributeRanges = $this->findAttributeRanges($tokens);

            foreach ($this->findArrays($tokens) as [$open, $close]) {
                if ($this->isInsideAttribute($open, $attributeRanges)
                    || $this->isMultiline($tokens, $open, $close)
                    || $this->hasComment($tokens, $open, $close)
                ) {
                    continue;
                }

                if ($this->splitArray($tokens, $open, $close)) {
                    $fixed = true;

                    break; // token positions changed, rescan
                }
            }

            if (1000 < ++$iterations) {
                throw new LogicException('MultilineArraysFixer did not converge.');
            }
        } while ($fixed);
    }

    /**
     * All short-syntax array literals as [opening index, closing index]
     * pairs in source order: a parent array always opens before the arrays
     * nested in it, so visiting left to right splits the parent first while
     * it is still on a single line.
     *
     * @return list<array{0: int, 1: int}>
     */
    private function findArrays(
        Tokens $tokens,
    ): array {
        $arrays = [];

        foreach ($tokens as $index => $token) {
            if ($token->isGivenKind(CT::T_ARRAY_BRACKET_OPEN)) {
                $arrays[] = [
                    $index,
                    $tokens->findBlockEnd(Tokens::BLOCK_TYPE_ARRAY_BRACKET, $index),
                ];
            }
        }

        return $arrays;
    }

    /**
     * The [start, end] token ranges of every attribute (#[...]) in the file,
     * used to keep arrays inside attributes on a single line.
     *
     * @return list<array{0: int, 1: int}>
     */
    private function findAttributeRanges(
        Tokens $tokens,
    ): array {
        $ranges = [];

        foreach ($tokens as $index => $token) {
            if ($token->isGivenKind(T_ATTRIBUTE)) {
                $ranges[] = [
                    $index,
                    $tokens->findBlockEnd(Tokens::BLOCK_TYPE_ATTRIBUTE, $index),
                ];
            }
        }

        return $ranges;
    }

    /**
     * The [first, last] token ranges of the items of one array, split at the
     * top-level commas; the whitespace around each item is trimmed off.
     *
     * @return list<array{0: int, 1: int}>
     */
    private function findItemRanges(
        Tokens $tokens,
        int    $open,
        int    $close,
    ): array {
        $separators = [$open];

        foreach ($this->findTopLevelCommas($tokens, $open + 1, $close - 1) as $comma) {
            $separators[] = $comma;
        }

        $separators[] = $close;
        $ranges       = [];

        for ($i = 0; $i < count($separators) - 1; ++$i) {
            [$first, $last] = $this->trimRange(
                $tokens,
                $separators[$i] + 1,
                $separators[$i + 1] - 1,
            );

            if ($first <= $last) {
                $ranges[] = [
                    $first,
                    $last,
                ];
            }
        }

        return $ranges;
    }

    /**
     * The comma indices that separate the items of one array, i.e. the commas
     * at nesting depth 0 inside it. Nested constructs (array literals, calls,
     * index accesses, class-like bodies) are jumped over with findBlockEnd(),
     * so a comma inside them is never returned.
     *
     * @return list<int>
     */
    private function findTopLevelCommas(
        Tokens $tokens,
        int    $start,
        int    $end,
    ): array {
        $commas = [];

        for ($i = $start; $i <= $end; ++$i) {
            $token = $tokens[$i];

            if ($token->isGivenKind(CT::T_ARRAY_BRACKET_OPEN)) {
                $i = $tokens->findBlockEnd(Tokens::BLOCK_TYPE_ARRAY_BRACKET, $i);

                continue;
            }

            if ($token->equals('[')) {
                $i = $tokens->findBlockEnd(Tokens::BLOCK_TYPE_INDEX_BRACKET, $i);

                continue;
            }

            if ($token->equals('(')) {
                $i = $tokens->findBlockEnd(Tokens::BLOCK_TYPE_PARENTHESIS, $i);

                continue;
            }

            if ($token->equals('{') || $token->isGivenKind(T_CURLY_OPEN)) {
                $i = $tokens->findBlockEnd(Tokens::BLOCK_TYPE_BRACE, $i);

                continue;
            }

            if ($token->equals(',')) {
                $commas[] = $i;
            }
        }

        return $commas;
    }

    /**
     * The indentation of the line that contains the given token. Tokens can
     * span several lines (a whitespace token usually does), so the tokens are
     * walked backwards until one contains a newline; the indent is what
     * follows its last newline.
     *
     * @throws ValueError
     */
    private function getLineIndent(
        Tokens $tokens,
        int    $index,
    ): string {
        $i      = $index;
        $buffer = '';

        while (0 <= $i) {
            $content  = $tokens[$i]->getContent();
            $position = strrpos($content, "\n");

            if (false !== $position) {
                $buffer = substr($content, $position + 1) . $buffer;

                break;
            }

            $buffer = $content . $buffer;
            --$i;
        }

        $stripped = ltrim($buffer);

        return substr($buffer, 0, strlen($buffer) - strlen($stripped));
    }

    /**
     * Whether the array carries a comment token; such arrays are skipped so a
     * comment is never dropped by the rewrite.
     */
    private function hasComment(
        Tokens $tokens,
        int    $open,
        int    $close,
    ): bool {
        for ($i = $open + 1; $i < $close; ++$i) {
            if ($tokens[$i]->isGivenKind([
                T_COMMENT,
                T_DOC_COMMENT,
            ])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the array opens inside one of the given attribute ranges.
     *
     * @param list<array{0: int, 1: int}> $attributeRanges
     */
    private function isInsideAttribute(
        int   $open,
        array $attributeRanges,
    ): bool {
        foreach ($attributeRanges as [$start, $end]) {
            if ($open > $start && $open < $end) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the array already spans several lines, i.e. any token between
     * the brackets contains a newline.
     */
    private function isMultiline(
        Tokens $tokens,
        int    $open,
        int    $close,
    ): bool {
        for ($i = $open + 1; $i < $close; ++$i) {
            if (str_contains($tokens[$i]->getContent(), "\n")) {
                return true;
            }
        }

        return false;
    }

    /**
     * Rebuilds the tokens between the brackets so that every item is on a
     * line of its own, indented one level below the line that carries the
     * opening bracket, with a trailing comma and the closing bracket on a
     * line of its own. Returns false when the array holds fewer than two
     * items and is therefore left as it is.
     *
     * @throws ValueError
     */
    private function splitArray(
        Tokens $tokens,
        int    $open,
        int    $close,
    ): bool {
        $items = $this->findItemRanges($tokens, $open, $close);

        if (2 > count($items)) {
            return false;
        }

        $baseIndent = $this->getLineIndent($tokens, $open);
        $itemIndent = $baseIndent . '    ';
        $last       = count($items) - 1;
        $newTokens  = [new Token([
            T_WHITESPACE,
            "\n" . $itemIndent,
        ])];

        foreach ($items as $index => [$first, $itemEnd]) {
            for ($i = $first; $i <= $itemEnd; ++$i) {
                $newTokens[] = $tokens[$i];
            }

            $newTokens[] = new Token(',');
            $newTokens[] = new Token([
                T_WHITESPACE,
                "\n" . ($index === $last ? $baseIndent : $itemIndent),
            ]);
        }

        $tokens->overrideRange($open + 1, $close - 1, $newTokens);

        return true;
    }

    /**
     * Trims the whitespace tokens off both ends of a token range.
     *
     * @return array{0: int, 1: int}
     */
    private function trimRange(
        Tokens $tokens,
        int    $start,
        int    $end,
    ): array {
        while ($start <= $end && $tokens[$start]->isGivenKind(T_WHITESPACE)) {
            ++$start;
        }

        while ($end >= $start && $tokens[$end]->isGivenKind(T_WHITESPACE)) {
            --$end;
        }

        return [
            $start,
            $end,
        ];
    }
}
