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
use PSBits\Qa\PhpCsFixer\Fixer\PropertyNamesAlignmentFixer;

final class PropertyNamesAlignmentFixerTest extends TestCase
{
    /**
     * @throws ExpectationFailedException
     */
    public function testAlignsArrowFunctionParameterNamesAndDefaultValues(): void
    {
        $code = <<<'php'
            <?php

            $foo = fn(
                array $variable1 = [],
                int $var2 = 0,
            ) => $variable1;
            php;

        self::assertSame(<<<'php'
            <?php

            $foo = fn(
                array $variable1 = [],
                int   $var2      = 0,
            ) => $variable1;
            php, $this->fix(new PropertyNamesAlignmentFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testAlignsClosureParameterNamesAndDefaultValues(): void
    {
        $code = <<<'php'
            <?php

            $foo = function (
                array $variable1 = [],
                int $var2 = 0,
            ) {
            };
            php;

        self::assertSame(<<<'php'
            <?php

            $foo = function (
                array $variable1 = [],
                int   $var2      = 0,
            ) {
            };
            php, $this->fix(new PropertyNamesAlignmentFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testAlignsConstructorParameterNamesAndDefaultValues(): void
    {
        $code = <<<'php'
            <?php

            class Demo
            {
                public function __construct(
                    private string $labelPath = '',
                    protected int $table = 0,
                ) {
                }
            }
            php;

        self::assertSame(<<<'php'
            <?php

            class Demo
            {
                public function __construct(
                    private string $labelPath = '',
                    protected int  $table     = 0,
                ) {
                }
            }
            php, $this->fix(new PropertyNamesAlignmentFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testAlignsFunctionParameterNamesAndDefaultValues(): void
    {
        $code = <<<'php'
            <?php

            function foo(
                array $variable1 = [],
                int $var2 = 0,
            ) {
            }
            php;

        self::assertSame(<<<'php'
            <?php

            function foo(
                array $variable1 = [],
                int   $var2      = 0,
            ) {
            }
            php, $this->fix(new PropertyNamesAlignmentFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testAlignsMethodParameterNamesAndDefaultValues(): void
    {
        $code = <<<'php'
            <?php

            class Demo
            {
                public function foo(
                    array $variable1 = [],
                    int $var2 = 0,
                    string $third,
                ) {
                }
            }
            php;

        self::assertSame(<<<'php'
            <?php

            class Demo
            {
                public function foo(
                    array  $variable1 = [],
                    int    $var2      = 0,
                    string $third,
                ) {
                }
            }
            php, $this->fix(new PropertyNamesAlignmentFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testAlignsPropertyNamesWithoutTouchingTheirAssignments(): void
    {
        $code = <<<'php'
            <?php

            class Demo
            {
                protected string $defaultLabelPath = '';
                protected int $tableName = 0;
            }
            php;

        self::assertSame(<<<'php'
            <?php

            class Demo
            {
                protected string $defaultLabelPath = '';
                protected int    $tableName = 0;
            }
            php, $this->fix(new PropertyNamesAlignmentFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testFixIsIdempotent(): void
    {
        $code = <<<'php'
            <?php

            class Demo
            {
                public function foo(
                    array $variable1 = [],
                    int $var2 = 0,
                    string $third,
                ) {
                }
            }
            php;
        $fixer = new PropertyNamesAlignmentFixer();
        $once  = $this->fix($fixer, $code);

        self::assertSame($once, $this->fix($fixer, $once));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testIgnoresMultilineParameterDeclarations(): void
    {
        $code = <<<'php'
            <?php

            class Demo
            {
                public function foo(
                    array $variable1 = [
                        1,
                    ],
                    int $var2 = 0,
                ) {
                }
            }
            php;

        self::assertSame($code, $this->fix(new PropertyNamesAlignmentFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testLeavesCallArgumentsAndClosureUseListsUntouched(): void
    {
        $code = <<<'php'
            <?php

            $result = foo(
                bar: 1,
                baz: 2,
            );

            $callback = function () use (
                $variable1,
                $var2
            ) {
            };
            php;

        self::assertSame($code, $this->fix(new PropertyNamesAlignmentFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testLeavesSingleLineSignatureUntouched(): void
    {
        $code = <<<'php'
            <?php

            class Demo
            {
                public function foo(array $variable1 = [], int $var2 = 0)
                {
                }
            }
            php;

        self::assertSame($code, $this->fix(new PropertyNamesAlignmentFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testSplitsBlocksOnBlankLine(): void
    {
        $code = <<<'php'
            <?php

            class Demo
            {
                public function foo(
                    array $variable1 = [],

                    int $var2 = 0,
                ) {
                }
            }
            php;

        self::assertSame($code, $this->fix(new PropertyNamesAlignmentFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    private function fix(
        PropertyNamesAlignmentFixer $fixer,
        string                      $code,
    ): string {
        $tokens = Tokens::fromCode($code);
        $fixer->fix(new SplFileInfo(__FILE__), $tokens);

        return $tokens->generateCode();
    }
}
