<?php

/**
 * Records WPGraphQL registrations for GraphQLTest.
 */

declare(strict_types=1);

use GetQuick\Email\Tests\Integration\GraphQLTest;

function register_graphql_object_type(string $name, array $config): void
{
    GraphQLTest::$fields[$name] = $config;
}

function register_graphql_field(string $type, string $name, array $config): void
{
    GraphQLTest::$fields[$type . '.' . $name] = $config;
}
