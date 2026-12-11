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
use PSBits\Qa\PhpCsFixer\Fixer\MultilineArraysFixer;

final class MultilineArraysFixerTest extends TestCase
{
    /**
     * @throws ExpectationFailedException
     */
    public function testDoesNotSplitCommasInsideCalls(): void
    {
        $code = "<?php\n\$a = [foo(1, 2), bar(3)];";

        self::assertSame(<<<'php'
            <?php
            $a = [
                foo(1, 2),
                bar(3),
            ];
            php, $this->fix(new MultilineArraysFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testFixIsIdempotent(): void
    {
        $code  = "<?php\n\$a = ['x' => ['p', 'q'], 'r' => 2];\n";
        $fixer = new MultilineArraysFixer();
        $once  = $this->fix($fixer, $code);

        self::assertSame($once, $this->fix($fixer, $once));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testLeavesAlreadyMultilineArrayAlone(): void
    {
        $code = <<<'php'
            <?php
            $a = [
                'x',
                'y',
            ];
            php;

        self::assertSame($code, $this->fix(new MultilineArraysFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testLeavesArrayWithCommentAlone(): void
    {
        $code = "<?php\n\$a = ['a' /* c */, 'b'];\n";

        self::assertSame($code, $this->fix(new MultilineArraysFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testLeavesAttributeArrayAlone(): void
    {
        $code = <<<'php'
            <?php
            #[Foo(['a', 'b'])]
            class Example {}
            php;

        self::assertSame($code, $this->fix(new MultilineArraysFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testLeavesDestructuringAlone(): void
    {
        $code = <<<'php'
            <?php
            [$a, $b] = [1, 2];
            php;

        self::assertSame(<<<'php'
            <?php
            [$a, $b] = [
                1,
                2,
            ];
            php, $this->fix(new MultilineArraysFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testLeavesEmptyArrayAlone(): void
    {
        $code = "<?php\n\$a = [];\n";

        self::assertSame($code, $this->fix(new MultilineArraysFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testLeavesSingleElementArrayAlone(): void
    {
        $code = "<?php\n\$a = ['only'];\n";

        self::assertSame($code, $this->fix(new MultilineArraysFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testLeavesTrailingCommaSingleElementArrayAlone(): void
    {
        $code = "<?php\n\$a = ['only',];\n";

        self::assertSame($code, $this->fix(new MultilineArraysFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testSplitsKeyedArrayKeepingItemSpacing(): void
    {
        $code = <<<'php'
            <?php
            $a = ['config' => 1, 'exclude' => true];
            php;

        self::assertSame(<<<'php'
            <?php
            $a = [
                'config' => 1,
                'exclude' => true,
            ];
            php, $this->fix(new MultilineArraysFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testSplitsNestedArraysParentFirst(): void
    {
        $code = "<?php\n\$a = ['x' => ['p', 'q'], 'r' => 2];";

        self::assertSame(<<<'php'
            <?php
            $a = [
                'x' => [
                    'p',
                    'q',
                ],
                'r' => 2,
            ];
            php, $this->fix(new MultilineArraysFixer(), $code));
    }

    /**
     * @throws ExpectationFailedException
     */
    public function testSplitsTwoElementArray(): void
    {
        $code = <<<'php'
            <?php
            $a = ['tx_news_domain_model_news', 'tx_calendarize_domain_model_event'];
            php;

        self::assertSame(<<<'php'
            <?php
            $a = [
                'tx_news_domain_model_news',
                'tx_calendarize_domain_model_event',
            ];
            php, $this->fix(new MultilineArraysFixer(), $code));
    }

    private function fix(
        MultilineArraysFixer $fixer,
        string               $code,
    ): string {
        $tokens = Tokens::fromCode($code);
        $fixer->fix(new SplFileInfo(__FILE__), $tokens);

        return $tokens->generateCode();
    }
}
