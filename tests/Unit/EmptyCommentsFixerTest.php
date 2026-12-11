<?php

declare(strict_types=1);

/*
 * This file is part of PSBits QA.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use PhpCsFixer\Tokenizer\Tokens;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\TestCase;
use PSBits\Qa\PhpCsFixer\Fixer\EmptyCommentsFixer;

final class EmptyCommentsFixerTest extends TestCase
{
    /**
     * @throws ExpectationFailedException
     */
    public function testCollapsesConsecutiveBlankStarLinesInADocblock(): void
    {
        $code = <<<'php'
            <?php

            final class Service
            {
                /**
                 * Does work.
                 *
                 *
                 * @throws \InvalidArgumentException
                 */
                public function run(): void
                {
                }
            }
            php;

        self::assertSame(<<<'php'
            <?php

            final class Service
            {
                /**
                 * Does work.
                 *
                 * @throws \InvalidArgumentException
                 */
                public function run(): void
                {
                }
            }
            php, $this->fix(new EmptyCommentsFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testCollapsesConsecutiveBlankStarLinesWithWindowsLineEndings(): void
    {
        $code = str_replace("\n", "\r\n", <<<'php'
            <?php

            final class Service
            {
                /**
                 * Does work.
                 *
                 *
                 * @throws \InvalidArgumentException
                 */
                public function run(): void
                {
                }
            }
            php);

        self::assertSame(str_replace("\n", "\r\n", <<<'php'
            <?php

            final class Service
            {
                /**
                 * Does work.
                 *
                 * @throws \InvalidArgumentException
                 */
                public function run(): void
                {
                }
            }
            php), $this->fix(new EmptyCommentsFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testDropsALeadingBlankStarLine(): void
    {
        $code = <<<'php'
            <?php

            final class Service
            {
                /**
                 *
                 * @throws \InvalidArgumentException
                 */
                public function run(): void
                {
                }
            }
            php;

        self::assertSame(<<<'php'
            <?php

            final class Service
            {
                /**
                 * @throws \InvalidArgumentException
                 */
                public function run(): void
                {
                }
            }
            php, $this->fix(new EmptyCommentsFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testDropsATrailingBlankStarLine(): void
    {
        $code = <<<'php'
            <?php

            final class Service
            {
                /**
                 * Does work.
                 *
                 */
                public function run(): void
                {
                }
            }
            php;

        self::assertSame(<<<'php'
            <?php

            final class Service
            {
                /**
                 * Does work.
                 */
                public function run(): void
                {
                }
            }
            php, $this->fix(new EmptyCommentsFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testFixIsIdempotent(): void
    {
        $code = <<<'php'
            <?php

            final class Service
            {
                /**
                 */
                public function run(): void
                {
                }
            }
            php;
        $fixer = new EmptyCommentsFixer();
        $once  = $this->fix($fixer, $code);

        self::assertSame($once, $this->fix($fixer, $once));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testKeepsASingleBlankStarLineInADocblock(): void
    {
        $code = <<<'php'
            <?php

            final class Service
            {
                /**
                 * Does work.
                 *
                 * @throws \InvalidArgumentException
                 */
                public function run(): void
                {
                }
            }
            php;

        self::assertSame($code, $this->fix(new EmptyCommentsFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testKeepsBlockCommentWithContent(): void
    {
        $code = <<<'php'
            <?php

            /*
             * The template code below is not php.
             */
            foo();
            php;

        self::assertSame($code, $this->fix(new EmptyCommentsFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testKeepsDocblockWithContent(): void
    {
        $code = <<<'php'
            <?php

            final class Service
            {
                /**
                 * Does work.
                 */
                public function run(): void
                {
                }
            }
            php;

        self::assertSame($code, $this->fix(new EmptyCommentsFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testKeepsDocblockWithOnlyTags(): void
    {
        $code = <<<'php'
            <?php

            final class Service
            {
                /**
                 * @param string $name
                 * @throws \InvalidArgumentException
                 */
                public function run(string $name): void
                {
                }
            }
            php;

        self::assertSame($code, $this->fix(new EmptyCommentsFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testKeepsNonEmptySingleLineComments(): void
    {
        $code = <<<'php'
            <?php

            // a remark
            foo(); // trailing
            php;

        self::assertSame($code, $this->fix(new EmptyCommentsFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testNormalizingBlankLinesIsIdempotent(): void
    {
        $code = <<<'php'
            <?php

            /*
             * First paragraph.


             * Second paragraph.
             */
            php;
        $fixer = new EmptyCommentsFixer();
        $once  = $this->fix($fixer, $code);

        self::assertSame($once, $this->fix($fixer, $once));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testReducesMixedBlankLinesToASingleBlankStarLine(): void
    {
        $code = <<<'php'
            <?php

            /*
             * First paragraph.
             *

             * Second paragraph.
             */
            foo();
            php;

        self::assertSame(<<<'php'
            <?php

            /*
             * First paragraph.
             *
             * Second paragraph.
             */
            foo();
            php, $this->fix(new EmptyCommentsFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testRemovesABlankLineWithoutStarPrefixInABlockComment(): void
    {
        $code = <<<'php'
            <?php

            /*
             * First paragraph.

             * Second paragraph.
             */
            foo();
            php;

        self::assertSame(<<<'php'
            <?php

            /*
             * First paragraph.
             * Second paragraph.
             */
            foo();
            php, $this->fix(new EmptyCommentsFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testRemovesABlankLineWithoutStarPrefixInADocblock(): void
    {
        $code = <<<'php'
            <?php

            final class Service
            {
                /**
                 * Does work.

                 * @throws \InvalidArgumentException
                 */
                public function run(): void
                {
                }
            }
            php;

        self::assertSame(<<<'php'
            <?php

            final class Service
            {
                /**
                 * Does work.
                 * @throws \InvalidArgumentException
                 */
                public function run(): void
                {
                }
            }
            php, $this->fix(new EmptyCommentsFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testRemovesADocblockThatOnlyCarriesBlankStarLines(): void
    {
        $code = <<<'php'
            <?php

            namespace App;

            final class Service
            {
                /**
                 *
                 *
                 */
                public function run(): void
                {
                }
            }
            php;

        self::assertSame(<<<'php'
            <?php

            namespace App;

            final class Service
            {
                public function run(): void
                {
                }
            }
            php, $this->fix(new EmptyCommentsFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testRemovesEmptyBlockComment(): void
    {
        $code = <<<'php'
            <?php

            /*
             */
            foo();
            php;

        self::assertSame(<<<'php'
            <?php

            foo();
            php, $this->fix(new EmptyCommentsFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testRemovesEmptyCommentBeforeCodeOnTheSameLine(): void
    {
        $code = <<<'php'
            <?php

            /* */ $value = 1;
            php;

        self::assertSame(<<<'php'
            <?php

            $value = 1;
            php, $this->fix(new EmptyCommentsFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testRemovesEmptyDocblock(): void
    {
        $code = <<<'php'
            <?php

            namespace App;

            final class Service
            {
                /**
                 */
                public function run(): void
                {
                }
            }
            php;

        self::assertSame(<<<'php'
            <?php

            namespace App;

            final class Service
            {
                public function run(): void
                {
                }
            }
            php, $this->fix(new EmptyCommentsFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testRemovesEmptySingleLineComment(): void
    {
        $code = <<<'php'
            <?php

            //
            foo();
            php;

        self::assertSame(<<<'php'
            <?php

            foo();
            php, $this->fix(new EmptyCommentsFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testRemovesInlineEmptyComment(): void
    {
        $code = <<<'php'
            <?php

            $value = foo( /* */ );
            php;

        self::assertSame(<<<'php'
            <?php

            $value = foo( );
            php, $this->fix(new EmptyCommentsFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testRemovesInlineEmptyDocblockAfterCode(): void
    {
        $code = <<<'php'
            <?php

            $value = 1; /** */
            php;

        self::assertSame(<<<'php'
            <?php

            $value = 1;
            php, $this->fix(new EmptyCommentsFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testRemovesSingleLineEmptyDocblock(): void
    {
        $code = <<<'php'
            <?php

            namespace App;

            final class Service
            {
                /** */
                public function run(): void
                {
                }
            }
            php;

        self::assertSame(<<<'php'
            <?php

            namespace App;

            final class Service
            {
                public function run(): void
                {
                }
            }
            php, $this->fix(new EmptyCommentsFixer(), $code));
    }

    private function fix(
        EmptyCommentsFixer $fixer,
        string             $code,
    ): string {
        $tokens = Tokens::fromCode($code);
        $fixer->fix(new SplFileInfo(__FILE__), $tokens);

        return $tokens->generateCode();
    }
}
