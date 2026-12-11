<?php

declare(strict_types=1);

/*
 * This file is part of PSBits QA.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

use PhpCsFixer\AbstractFixer;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\GeneratorNotSupportedException;
use PHPUnit\Framework\TestCase;
use PSBits\Qa\PhpCsFixer\Fixer\AlphabeticalArrayKeysFixer;
use PSBits\Qa\PhpCsFixer\Fixer\BlockCommentsFixer;
use PSBits\Qa\PhpCsFixer\Fixer\ClassBlockSeparationFixer;
use PSBits\Qa\PhpCsFixer\Fixer\ClassPhpdocCleanupFixer;
use PSBits\Qa\PhpCsFixer\Fixer\DocblockOpeningFixer;
use PSBits\Qa\PhpCsFixer\Fixer\EmptyCommentsFixer;
use PSBits\Qa\PhpCsFixer\Fixer\FunctionImportsFixer;
use PSBits\Qa\PhpCsFixer\Fixer\MultilineArraysFixer;
use PSBits\Qa\PhpCsFixer\Fixer\PropertyNamesAlignmentFixer;
use PSBits\Qa\PhpCsFixer\Fixer\TypedConstantFixer;

final class FixerNamesTest extends TestCase
{
    /**
     * @throws ExpectationFailedException
     * @throws GeneratorNotSupportedException
     * @throws TypeError
     */
    public function testFixerDefinitionsAreComplete(): void
    {
        foreach ($this->fixers() as $fixer) {
            $definition = $fixer->getDefinition();

            self::assertNotSame('', $definition->getSummary(), get_class($fixer));
            self::assertNotEmpty($definition->getCodeSamples(), get_class($fixer));
        }
    }

    /**
     * @throws ExpectationFailedException
     * @throws TypeError
     */
    public function testFixerRuleNamesAreStableAcrossNamespaces(): void
    {
        $expected = [
            AlphabeticalArrayKeysFixer::class   => 'PSBits/alphabetical_array_keys',
            BlockCommentsFixer::class           => 'PSBits/block_comments',
            ClassBlockSeparationFixer::class    => 'PSBits/class_block_separation',
            ClassPhpdocCleanupFixer::class      => 'PSBits/class_phpdoc_cleanup',
            DocblockOpeningFixer::class         => 'PSBits/docblock_opening',
            EmptyCommentsFixer::class           => 'PSBits/empty_comments',
            FunctionImportsFixer::class         => 'PSBits/function_imports',
            MultilineArraysFixer::class         => 'PSBits/multiline_arrays',
            PropertyNamesAlignmentFixer::class  => 'PSBits/property_names_alignment',
            TypedConstantFixer::class           => 'PSBits/typed_constant',
        ];
        $actual = [];

        foreach ($this->fixers() as $fixer) {
            $actual[get_class($fixer)] = $fixer->getName();
        }

        self::assertSame($expected, $actual);
    }

    /**
     * @return list<AbstractFixer>
     */
    private function fixers(): array
    {
        return [
            new AlphabeticalArrayKeysFixer(),
            new BlockCommentsFixer(),
            new ClassBlockSeparationFixer(),
            new ClassPhpdocCleanupFixer(),
            new DocblockOpeningFixer(),
            new EmptyCommentsFixer(),
            new FunctionImportsFixer(),
            new MultilineArraysFixer(),
            new PropertyNamesAlignmentFixer(),
            new TypedConstantFixer(),
        ];
    }
}
