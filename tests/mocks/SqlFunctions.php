<?php

/**
 * Mock SQL functions for testing
 */

if (!function_exists('sqlQuery')) {
    function sqlQuery($statement, $binds = [])
    {
        return $GLOBALS['mockSqlQueryResult'] ?? [];
    }
}

if (!function_exists('sqlStatement')) {
    function sqlStatement($statement, $binds = [])
    {
        return new class () {
            public function fetch_array()
            {
                return false;
            }
        };
    }
}

if (!function_exists('sqlStatementThrowException')) {
    function sqlStatementThrowException($statement, $binds = [])
    {
        return sqlStatement($statement, $binds);
    }
}

if (!function_exists('sqlFetchArray')) {
    function sqlFetchArray($resource)
    {
        return false;
    }
}

if (!function_exists('sqlListFields')) {
    function sqlListFields($table)
    {
        return [];
    }
}

if (!function_exists('escape_table_name')) {
    function escape_table_name($name)
    {
        return $name;
    }
}
