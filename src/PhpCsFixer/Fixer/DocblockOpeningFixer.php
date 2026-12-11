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
use function preg_match;
use function str_ends_with;
use function str_starts_with;
use function substr;
use function trim;

use const T_DOC_COMMENT;

/**
 * Lifts the content of a docblock's opening line onto its own star line.
 *
 * A multi-line docblock whose opening line carries content - a tag such as
 * return or a description - is rewritten so the opening line is a bare
 * comment start and the content becomes the first star line, indented like
 * the docblock's other continuation lines. Single-line docblocks are a
 * deliberate compact form and stay untouched.
 *
 * Only the opening line is moved: the blank line between a lifted
 * description and the tags is inserted by phpdoc_separation and the tag
 * order by phpdoc_order, so this fixer runs before both of them.
 *
 * Like the other docblock fixers, this class works on the token list: a
 * docblock is a T_DOC_COMMENT token carrying its full text, so the lift is
 * plain string handling. The token's first line carries no leading
 * indentation (it is a separate whitespace token before the docblock) while
 * the continuation lines carry their own, so the lifted line copies the star
 * prefix of the first continuation line to stay aligned.
 */
final class DocblockOpeningFixer extends AbstractFixer
{
    /**
     * Lifts the content of the opening line of a multi-line docblock onto
     * its own star line; the content is returned unchanged when there is
     * nothing to lift (a single-line docblock, a bare opening line or no
     * continuation line carrying a star).
     *
     * @throws ValueError
     */
    private static function liftOpeningLine(
        string $content,
    ): string {
        $lines = explode("\n", $content);

        if (2 > count($lines) || !str_starts_with($lines[0], '/**')) {
            return $content;
        }

        $inline = trim(substr($lines[0], 3));

        if ('' === $inline) {
            return $content;
        }

        $prefix = null;

        for ($index = 1; $index < count($lines); ++$index) {
            if (1 === preg_match('/^(\s*\*)/', $lines[$index], $matches)) {
                $prefix = $matches[1];

                break;
            }
        }

        if (null === $prefix) {
            return $content;
        }

        $ending = str_ends_with($lines[0], "\r") ? "\r" : '';

        return implode("\n", [
            '/**' . $ending,
            $prefix . ' ' . $inline . $ending,
            ...array_slice($lines, 1),
        ]);
    }

    public function getDefinition(): FixerDefinitionInterface
    {
        return new FixerDefinition(
            'Moves content on the opening line of a multi-line docblock to its own star line.',
            [
                new CodeSample(
                    <<<'PHP'
                        <?php

                        final class Demo
                        {
                            /** @return list<array<string, mixed>>
                             * @throws Exception
                             */
                            public function run(): array
                            {
                                return [];
                            }
                        }
                        PHP
                ),
            ],
        );
    }

    public function getName(): string
    {
        return 'PSBits/docblock_opening';
    }

    /**
     * {@inheritdoc}
     *
     * Must run before PhpdocOrderFixer (-2) and PhpdocSeparationFixer (-3),
     * so the lifted docblock is ordered and separated by them within the
     * same pass.
     */
    public function getPriority(): int
    {
        return -1;
    }

    public function isCandidate(Tokens $tokens): bool
    {
        return $tokens->isTokenKindFound(T_DOC_COMMENT);
    }

    /**
     * @throws ValueError
     */
    protected function applyFix(
        SplFileInfo $file,
        Tokens      $tokens,
    ): void {
        foreach ($tokens as $index => $token) {
            if (!$token->isGivenKind(T_DOC_COMMENT)) {
                continue;
            }

            $content = $token->getContent();
            $lifted  = self::liftOpeningLine($content);

            if ($lifted !== $content) {
                $tokens[$index] = new Token([
                    T_DOC_COMMENT,
                    $lifted,
                ]);
            }
        }
    }
}
