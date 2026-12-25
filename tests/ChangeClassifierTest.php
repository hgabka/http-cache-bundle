<?php

namespace Hgabka\HttpCacheBundle\Tests;

use Hgabka\HttpCacheBundle\EventListener\ChangeClassifier;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(ChangeClassifier::class)]
class ChangeClassifierTest extends TestCase
{
    private const string TRANSLATION = 'Hgabka\NodeBundle\Entity\NodeTranslation';

    private const array PAGE = ['id' => 7, 'locale' => 'hu', 'url' => 'rolunk/csapat', 'parentUrl' => 'rolunk'];

    public function testAContentSaveOfATranslationIsThePage(): void
    {
        $this->assertSame([self::PAGE], new ChangeClassifier()->classify($this->translation(), self::TRANSLATION, true, ['updated', 'publicNodeVersion']));
    }

    public function testAVersionLeadsToItsPage(): void
    {
        $version = new class($this->translation()) {
            public function __construct(private readonly object $translation)
            {
            }

            public function getNodeTranslation(): object
            {
                return $this->translation;
            }
        };

        $this->assertSame([self::PAGE], new ChangeClassifier()->classify($version, 'Hgabka\NodeBundle\Entity\NodeVersion', false, []));
    }

    public function testPageContentDoesNotNameAPage(): void
    {
        $this->assertSame([], new ChangeClassifier()->classify(new stdClass(), 'Hgabka\PagePartBundle\Entity\PagePartRef', false, []));
    }

    /**
     * @return iterable<string, array{string, bool, list<string>}>
     */
    public static function global(): iterable
    {
        yield 'new translation' => [self::TRANSLATION, false, []];
        yield 'title' => [self::TRANSLATION, true, ['updated', 'title']];
        yield 'published for the first time' => [self::TRANSLATION, true, ['online']];
        yield 'node' => ['Hgabka\NodeBundle\Entity\Node', true, ['hiddenFromNav']];
        yield 'menu' => ['Hgabka\MenuBundle\Entity\MenuItem', true, []];
        yield 'entity of the project' => ['App\Entity\Technology', true, []];
    }

    /**
     * @param list<string> $fields
     */
    #[DataProvider('global')]
    public function testEverythingElseMayBeSeenAnywhere(string $class, bool $isUpdate, array $fields): void
    {
        $this->assertNull(new ChangeClassifier()->classify($this->translation(), $class, $isUpdate, $fields));
    }

    private function translation(): object
    {
        return new class {
            public function getNode(): object
            {
                return new class {
                    public function getId(): int
                    {
                        return 7;
                    }

                    public function getParent(): object
                    {
                        return new class {
                            public function getNodeTranslation(string $lang, bool $includeOffline): object
                            {
                                return new class {
                                    public function getUrl(): string
                                    {
                                        return 'rolunk';
                                    }
                                };
                            }
                        };
                    }
                };
            }

            public function getLang(): string
            {
                return 'hu';
            }

            public function getUrl(): string
            {
                return 'rolunk/csapat';
            }
        };
    }
}
