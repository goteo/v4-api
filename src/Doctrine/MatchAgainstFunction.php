<?php

namespace App\Doctrine;

use Doctrine\ORM\Query\SqlWalker;
use DoctrineExtensions\Query\Mysql\MatchAgainst;

/**
 * `MATCH (...) AGAINST (...)` DQL function safe to use on Gedmo translatable fields.
 *
 * Gedmo's TranslationWalker rewrites every `alias.field` of a translatable field into `COALESCE(translation, alias.field)`,
 * which MATCH rejects as it only accepts indexed columns. Backtick-quoted columns are left alone by the walker,
 * so MATCH always runs on the FULLTEXT indexed column of the original content.
 */
final class MatchAgainstFunction extends MatchAgainst
{
    public function getSql(SqlWalker $walker): string
    {
        $fields = \array_map(
            static fn($pathExp) => \preg_replace('/^(\w+)\.(\w+)$/', '`$1`.`$2`', $pathExp->dispatch($walker)),
            $this->pathExp
        );

        $against = $walker->walkStringPrimary($this->against)
            .($this->booleanMode ? ' IN BOOLEAN MODE' : '')
            .($this->queryExpansion ? ' WITH QUERY EXPANSION' : '');

        return \sprintf('MATCH (%s) AGAINST (%s)', \implode(', ', $fields), $against);
    }
}
