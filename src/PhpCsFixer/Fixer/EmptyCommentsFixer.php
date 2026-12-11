<?php

declare(strict_types=1);

/*
 * This file is part of PSBits QA.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace PSBits\Qa\PhpCsFixer\Fixer;

use PhpCsFixer\AbstractFixer;
use PhpCsFixer\FixerDefinition\CodeSample;
use PhpCsFixer\FixerDefinition\FixerDefinition;
use PhpCsFixer\FixerDefinition\FixerDefinitionInterface;
use PhpCsFixer\Tokenizer\Token;
use PhpCsFixer\Tokenizer\Tokens;
use SplFileInfo;
use ValueError;

use function array_slice;
use function count;
use function explode;
use function implode;
use function str_contains;
use function str_ends_with;
use function str_starts_with;
use function strrpos;
use function substr;
use function trim;

use const T_COMMENT;
use const T_DOC_COMMENT;
use const T_WHITESPACE;

/**
 * Removes comments that carry no content: empty docblocks, empty block
 * comments and single-line comments without text (// or #).
 *
 * The blank lines inside a block comment or docblock are normalized:
 * a line that carries nothing but whitespace is dropped, and runs of
 * consecutive blank star lines are reduced to a single blank line.
 *
 * The empty docblocks are mainly left behind by the no_superfluous_phpdoc_tags
 * fixer, which drops the redundant tags but keeps the docblock shell.
 *
 * A docblock must not start or end with a blank star line either - the
 * leading and trailing " *" lines are dropped before the emptiness
 * check, so a shell of " *" lines becomes an empty docblock and is
 * removed with it.
 *
 * The fixer works on the token list: docblocks are T_DOC_COMMENT tokens,
 * every other comment style is a T_COMMENT token, and each comment
 * carries its full text as content, so the normalizations and the
 * emptiness check are plain string handling.
 */
final class EmptyCommentsFixer extends AbstractFixer
{
    /**
     * A comment is empty when nothing but the delimiters (and, for block
     * comments, the star prefixes of the inner lines) is left of it.
     */
    private static function isEmpty(string $content): bool
    {
        if (str_starts_with($content, '/**')) {
            $inner = substr($content, 3, -2);
        } elseif (str_starts_with($content, '/*')) {
            $inner = substr($content, 2, -2);
        } elseif (str_starts_with($content, '//') || str_starts_with($content, '#')) {
            return '' === trim(substr($content, 2));
        } else {
            return false;
        }

        foreach (explode("\n", $inner) as $line) {
            $line = preg_replace('/^\s*\*?/', '', $line);

            if ('' !== trim($line)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Normalizes the blank lines inside a block comment or docblock.
     *
     * Lines that carry nothing but whitespace are dropped; runs of
     * consecutive blank star lines are reduced to a single blank line,
     * the line that survives a run keeps the form of the first line of
     * the run.
     */
    private static function normalizeBlankLines(string $content): string
    {
        $lines = explode("\n", $content);

        if (2 > count($lines)) {
            return $content;
        }

        $result      = [];
        $starBlanked = false;

        foreach ($lines as $line) {
            if (1 === preg_match('/^[ \t]*\r?$/', $line)) {
                continue;
            }

            $starBlank = 1 === preg_match('/^[ \t]*\*[ \t]*\r?$/', $line);

            if (true === $starBlanked && true === $starBlank) {
                continue;
            }

            $result[]    = $line;
            $starBlanked = $starBlank;
        }

        return implode("\n", $result);
    }

    /**
     * Drops the blank star lines at the top and bottom of a multi-line
     * docblock (the " *" lines right after the opening /** and right
     * before the closing delimiter); single-line docblocks have no
     * inner lines and are returned unchanged.
     */
    private static function trimBlankStarLines(string $content): string
    {
        if (
            !str_starts_with($content, '/**')
            || !str_ends_with($content, '*/')
            || !str_contains($content, "\n")
        ) {
            return $content;
        }

        $lines = explode("\n", $content);
        $start = 1;
        $end   = count($lines);

        while ($start < $end - 1 && 1 === preg_match('/^[ \t]*\*[ \t]*\r?$/', $lines[$start])) {
            ++$start;
        }

        while ($end - 1 > $start && 1 === preg_match('/^[ \t]*\*[ \t]*\r?$/', $lines[$end - 2])) {
            --$end;
        }

        if (1 === $start && count($lines) === $end) {
            return $content;
        }

        return implode("\n", [
            ...array_slice($lines, 0, 1),
            ...array_slice($lines, $start, $end - $start - 1),
            ...array_slice($lines, count($lines) - 1),
        ]);
    }

    public function getDefinition(): FixerDefinitionInterface
    {
        return new FixerDefinition(
            'Removes empty comments and docblocks without content, drops the blank star lines at the top and bottom of docblocks, drops the blank lines without a star prefix inside block comments and docblocks and reduces runs of consecutive blank star lines to a single blank line.',
            [
                new CodeSample(
                    <<<'PHP'
                        <?php

                        class Demo
                        {
                            /**
                             */
                            public function run(): void
                            {
                            }
                        }

                        PHP
                ),
                new CodeSample(
                    <<<'PHP'
                        <?php

                        class Demo
                        {
                            /**
                             *
                             * @throws \RuntimeException
                             */
                            public function run(): void
                            {
                            }
                        }

                        PHP
                ),
                new CodeSample(
                    <<<'PHP'
                        <?php

                        /*
                         * First paragraph.


                         * Second paragraph.
                         */

                        PHP
                ),
                new CodeSample(
                    <<<'PHP'
                        <?php

                        class Demo
                        {
                            /**
                             * Does work.
                             *
                             *
                             * @throws \RuntimeException
                             */
                            public function run(): void
                            {
                            }
                        }

                        PHP
                ),
            ],
        );
    }

    public function getName(): string
    {
        return 'PSBits/empty_comments';
    }

    /**
     * {@inheritdoc}
     *
     * Must run after NoSuperfluousPhpdocTagsFixer, which leaves the empty
     * docblock shells behind.
     */
    public function getPriority(): int
    {
        return -10;
    }

    public function isCandidate(Tokens $tokens): bool
    {
        return $tokens->isTokenKindFound(T_DOC_COMMENT) || $tokens->isTokenKindFound(T_COMMENT);
    }

    /**
     * Backwards, so the tokens cleared or rewritten by a removal (the
     * direct neighbours of the comment) are never visited for removal
     * themselves.
     *
     * @throws ValueError
     */
    protected function applyFix(
        SplFileInfo $file,
        Tokens      $tokens,
    ): void {
        for ($index = count($tokens) - 1; 0 <= $index; --$index) {
            $token = $tokens[$index];

            if (!$token->isGivenKind([
                T_DOC_COMMENT,
                T_COMMENT,
            ])) {
                continue;
            }

            $content = $token->getContent();

            if (str_starts_with($content, '/*')) {
                $normalized = self::normalizeBlankLines($content);

                if ($token->isGivenKind(T_DOC_COMMENT)) {
                    $normalized = self::trimBlankStarLines($normalized);
                }

                if ($normalized !== $content) {
                    $tokens[$index] = new Token([
                        $token->getId(),
                        $normalized,
                    ]);
                    $content = $normalized;
                }
            }

            if (!self::isEmpty($content)) {
                continue;
            }

            $this->removeComment($tokens, $index);
        }
    }

    /**
     * Removes the comment at $index together with the rest of its line
     * (a comment standing on its own) or the surrounding space
     * (a comment sitting on a line with code).
     *
     * Whitespace tokens are contiguous, so the line ownership is decided
     * by the single tokens right before and after the comment. A
     * whitespace token can span several lines, so dropping a whole line
     * means cutting the token at the newline inside its content.
     *
     * @throws ValueError
     */
    private function removeComment(
        Tokens $tokens,
        int    $index,
    ): void {
        $size      = count($tokens);
        $prevIndex = $index - 1;
        $nextIndex = $index + 1;
        $ownLine   = 0 > $prevIndex
            || ($tokens[$prevIndex]->isGivenKind(T_WHITESPACE) && str_contains($tokens[$prevIndex]->getContent(), "\n"));

        if (true === $ownLine && $nextIndex < $size) {
            $next = $tokens[$nextIndex];

            $ownLine = !$next->isGivenKind(T_WHITESPACE)
                ? false
                : str_contains($next->getContent(), "\n");
        }

        if (true === $ownLine) {
            if (0 <= $prevIndex && $tokens[$prevIndex]->isGivenKind(T_WHITESPACE)) {
                $content   = $tokens[$prevIndex]->getContent();
                $lastBreak = strrpos($content, "\n");

                // drop the indentation of the comment's own line
                $tokens[$prevIndex] = new Token([
                    T_WHITESPACE,
                    substr($content, 0, $lastBreak + 1),
                ]);
            }

            if ($nextIndex < $size && $tokens[$nextIndex]->isGivenKind(T_WHITESPACE)) {
                $content   = $tokens[$nextIndex]->getContent();
                $nextBreak = strpos($content, "\n");

                $rest = false !== $nextBreak ? substr($content, $nextBreak + 1) : '';

                if ('' === $rest) {
                    $tokens->clearAt($nextIndex);
                } else {
                    // keep the indentation of the following line
                    $tokens[$nextIndex] = new Token([
                        T_WHITESPACE,
                        $rest,
                    ]);
                }
            }
        } elseif ($nextIndex < $size && $tokens[$nextIndex]->isGivenKind(T_WHITESPACE) && !str_contains($tokens[$nextIndex]->getContent(), "\n")) {
            // drop the space between the comment and the following code
            $tokens->clearAt($nextIndex);
        } elseif (0 <= $prevIndex && $tokens[$prevIndex]->isGivenKind(T_WHITESPACE)) {
            // drop the space between the preceding code and the comment
            $tokens->clearAt($prevIndex);
        }

        $tokens->clearAt($index);
    }
}
