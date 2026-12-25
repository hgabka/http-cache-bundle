<?php

namespace Hgabka\HttpCacheBundle\EventListener;

/**
 * Tells whether a changed entity is only the content of a page (and which one), or something that may be seen anywhere
 * (menu, lists, settings, ...). When in doubt, it is the latter.
 *
 * The node and page part bundles are not dependencies, hence the class names and the method_exists() calls.
 */
final class ChangeClassifier
{
    private const string NODE_TRANSLATION = 'Hgabka\NodeBundle\Entity\NodeTranslation';

    private const string NODE_VERSION = 'Hgabka\NodeBundle\Entity\NodeVersion';

    // the content of one page: they do not tell which one, the version of the page does in the same request
    private const array CONTENT = [
        'Hgabka\NodeBundle\Entity\HasNodeInterface',
        'Hgabka\PagePartBundle\Helper\PagePartInterface',
        'Hgabka\PagePartBundle\Entity\PagePartRef',
        'Hgabka\SeoBundle\Entity\Seo',
    ];

    // fields of a translation that show up in the menu, the lists or the links of other pages
    private const array GLOBAL_FIELDS = ['node', 'lang', 'title', 'slug', 'url', 'online', 'weight'];

    /**
     * @param string       $class         the class of the entity
     * @param bool         $isUpdate      false: inserted or deleted
     * @param list<string> $changedFields
     *
     * @return null|list<array{id: int, locale: string, url: string, parentUrl: null|string}> null: it may be seen anywhere
     */
    public function classify(object $entity, string $class, bool $isUpdate, array $changedFields): ?array
    {
        if (is_a($class, self::NODE_TRANSLATION, true)) {
            return $isUpdate && [] === array_intersect(self::GLOBAL_FIELDS, $changedFields) ? $this->page($entity) : null;
        }

        if (is_a($class, self::NODE_VERSION, true)) {
            $translation = method_exists($entity, 'getNodeTranslation') ? $entity->getNodeTranslation() : null;

            return is_object($translation) ? $this->page($translation) : null;
        }

        foreach (self::CONTENT as $content) {
            if (is_a($class, $content, true)) {
                return [];
            }
        }

        return null;
    }

    /**
     * @return null|list<array{id: int, locale: string, url: string, parentUrl: null|string}>
     */
    private function page(object $translation): ?array
    {
        if (!method_exists($translation, 'getNode') || !method_exists($translation, 'getLang') || !method_exists($translation, 'getUrl')) {
            return null;
        }

        $node = $translation->getNode();
        if (!is_object($node) || !method_exists($node, 'getId') || !method_exists($node, 'getParent') || null === $node->getId()) {
            return null;
        }

        $locale = (string) $translation->getLang();
        $parent = $node->getParent();
        $parentTranslation = is_object($parent) && method_exists($parent, 'getNodeTranslation') ? $parent->getNodeTranslation($locale, true) : null;

        return [[
            'id' => (int) $node->getId(),
            'locale' => $locale,
            // as in the headless API: "" is the home page
            'url' => trim((string) $translation->getUrl(), '/'),
            'parentUrl' => is_object($parentTranslation) && method_exists($parentTranslation, 'getUrl') ? trim((string) $parentTranslation->getUrl(), '/') : null,
        ]];
    }
}
