<?php

namespace App\Filter;

use ApiPlatform\Doctrine\Orm\Filter\AbstractFilter;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\PropertyInfo\Type;

/**
 * Word based search ordered by relevance, using the database FULLTEXT index on the property.
 *
 * The value is split into words and each word is matched as a prefix (`sui` finds `suiza`).
 * Rows containing the whole value as a substring are also returned, so short words
 * (below the FULLTEXT minimum length of 3) keep working.
 *
 * The property must have a FULLTEXT index: `#[ORM\Index(fields: ['foo'], flags: ['fulltext'])]`
 */
final class FulltextFilter extends AbstractFilter
{
    /**
     * MariaDB `innodb_ft_min_token_size` default.
     */
    public const MIN_WORD_LENGTH = 3;

    protected function filterProperty(
        string $property,
        $value,
        QueryBuilder $queryBuilder,
        QueryNameGeneratorInterface $queryNameGenerator,
        string $resourceClass,
        ?Operation $operation = null,
        array $context = [],
    ): void {
        if (
            !\is_string($value)
            || \trim($value) === ''
            || !$this->isPropertyEnabled($property, $resourceClass)
            || !$this->isPropertyMapped($property, $resourceClass)
        ) {
            return;
        }

        $rootAlias = $queryBuilder->getRootAliases()[0];
        $field = \sprintf('%s.%s', $rootAlias, $property);
        $fulltextParameter = $queryNameGenerator->generateParameterName($property);
        $likeParameter = $queryNameGenerator->generateParameterName($property);
        $scoreAlias = $queryNameGenerator->generateJoinAlias('score');
        $match = \sprintf('MATCH(%s) AGAINST(:%s BOOLEAN)', $field, $fulltextParameter);

        // ponytail: OR LIKE forces a full scan like the previous partial search, drop it if the table gets too big
        $queryBuilder
            ->andWhere(\sprintf('%s > 0 OR %s LIKE :%s', $match, $field, $likeParameter))
            ->addSelect(\sprintf('%s AS HIDDEN %s', $match, $scoreAlias))
            ->addOrderBy($scoreAlias, 'DESC')
            // Ordering here skips the collection default order, keep it as tie-breaker for stable pagination
            ->addOrderBy(\sprintf('%s.%s', $rootAlias, $this->getClassMetadata($resourceClass)->getSingleIdentifierFieldName()), 'DESC')
            ->setParameter($fulltextParameter, self::toBooleanQuery($value))
            ->setParameter($likeParameter, \sprintf('%%%s%%', \addcslashes($value, '%_\\')))
        ;
    }

    /**
     * Strips boolean mode operators from user input and makes every word a prefix search.
     *
     * Words below the FULLTEXT minimum length are dropped: they are not indexed,
     * and as prefixes (`de*`) they would match unrelated longer words (`desarrollo`).
     */
    public static function toBooleanQuery(string $value): string
    {
        $words = \preg_split('/[\s+\-<>()~*"@]+/u', $value, -1, \PREG_SPLIT_NO_EMPTY);
        $words = \array_filter($words, static fn($word) => \mb_strlen($word) >= self::MIN_WORD_LENGTH);

        return \implode(' ', \array_map(static fn($word) => "$word*", $words));
    }

    public function getDescription(string $resourceClass): array
    {
        $description = [];
        foreach (\array_keys($this->properties ?? []) as $property) {
            $description[$property] = [
                'property' => $property,
                'type' => Type::BUILTIN_TYPE_STRING,
                'required' => false,
                'description' => 'Word based search, results are sorted by relevance.',
            ];
        }

        return $description;
    }
}
