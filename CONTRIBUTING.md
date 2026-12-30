# Contributing

Thanks for your interest in contributing! :tada:

## Issues

Found a bug or have a feature request? [Create an issue](https://github.com/Open-WP-Club/wp-internal-linking/issues/new).

### Bug Reports
Please include:
- WordPress version
- PHP version
- Plugin version
- Steps to reproduce
- Expected vs actual behavior
- Any error messages or logs

### Feature Requests
Describe the problem you want to solve and why the feature would be useful.

## Pull Requests

1. **Fork** the repository
2. **Create a branch** for your changes: `git checkout -b feature-name`
3. **Make your changes** following our coding standards
4. **Test** your changes on a WordPress installation
5. **Commit** with clear messages describing your changes
6. **Push** to your fork and submit a pull request

### Code Standards

- Follow the [Open WP Club plugin standards](https://github.com/Open-WP-Club/.github/blob/main/STANDARDS.md) and the [WordPress Coding Standards](https://developer.wordpress.org/coding-standards/)
- Sanitize every input and escape every output
- Wrap user-facing strings in gettext calls with the plugin's text domain
- Support PHP 8.2+ and the current WordPress version with the 2–3 major versions before it; no code for older versions

## Quality checks

`composer install` also installs git hooks from
[openwpclub/dev-tools](https://github.com/Open-WP-Club/dev-tools): the
pre-commit hook checks the staged files (coding standard and security sniffs,
secrets, `ABSPATH` guards), the pre-push hook runs every check, PHPStan and the
tests included. Run them yourself with `composer check`, and let PHPCS fix the
formatting with `vendor/bin/owc-check --fix`. CI runs the same checks.

Findings that predate the checks are listed in `phpcs.baseline.xml` and
`phpstan-baseline.neon`; new code must be clean. When you fix one, run
`vendor/bin/owc-check --baseline` to shrink the baseline.

## Questions?

Feel free to open an issue for any questions about contributing.
