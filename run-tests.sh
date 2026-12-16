#!/bin/bash

# Run unit tests for the OpenEMR Patient Chart Summary module
# This script should be run from the module's root directory

# Set up environment
MODULE_DIR="$( cd "$( dirname "${BASH_SOURCE[0]}" )" && pwd )"
OPENEMR_DIR="$(dirname "$(dirname "$(dirname "$(dirname "$MODULE_DIR")")")")"

# Check if PHPUnit is installed
if [ ! -f "$MODULE_DIR/vendor/bin/phpunit" ]; then
    echo "PHPUnit not found. Installing dependencies..."
    cd "$MODULE_DIR" && composer install
fi

# Run the tests
echo "Running unit tests for OpenEMR Patient Chart Summary module..."
cd "$MODULE_DIR" && ./vendor/bin/phpunit --configuration phpunit.xml

# Check the exit code
if [ $? -eq 0 ]; then
    echo "All tests passed successfully!"
    exit 0
else
    echo "Some tests failed. Please check the output above for details."
    exit 1
fi
