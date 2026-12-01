# Genesis tests: PHP 8.3 (baseline)

> Tests are organised per PHP version (`tests/php83`, `tests/php84`, `tests/php85`) plus `tests/integration`.
> How to run them on PHP 8.3, 8.4 and 8.5: see [tests/README.md](../README.md) (`php bin/test`).

This test suite validates Genesis on the minimum supported PHP 8.3 runtime and the fully supported PHP 8.4 runtime. It includes tests for critical components affected by PHP language changes and deprecations.

## Test Categories

### Framework Tests
Tests core Genesis framework functionality:
- Genesis instance creation and container access
- Service registration and retrieval 
- Debug functionality

### Platform Tests
Tests platform-specific functionality:
- Platform detection
- Joomla-specific features
- WordPress-specific features

### Component Tests
Tests individual components:
- PHP 8.3 type system (nullable and union types)
- Trait compatibility
- Twig integration (filters, functions, extensions)

## Running Tests

Run the tests using PHPUnit:

```bash
# From the Genesis root directory: both suites on PHP 8.3, 8.4 and 8.5
php bin/test
```

## Adding New Tests

To add new PHP 8.3 compatibility tests:

1. Create a new test file in the appropriate directory:
   - `tests/php83/Framework/` for core framework tests
   - `tests/php83/Platform/` for platform-specific tests
   - `tests/php83/Component/` for component tests

2. Tests should extend `PHPUnit\Framework\TestCase`

3. Focus on PHP 8.3 specific features like:
   - Proper handling of nullable and union types
   - Deprecation warnings or errors
   - New language feature compatibility

## Reporting Issues

If you find PHP 8.3 compatibility issues, please open an issue on GitHub with:
- Detailed description of the issue
- Steps to reproduce
- PHP 8.3 error messages or warnings
- Suggestions for fixes if available
