# Contributing to The Bible Plugin

Thank you for helping get God's Word into people's hands. The Bible Plugin is maintained by Reaching Asia, Inc. and kept free by volunteers and supporters.

## Where to go

| You want to… | Go to |
| --- | --- |
| Get help installing or setting up the plugin on your site | [Support guides](https://support.thebibleplugin.com/docs/), then a [support ticket](https://ticket.thebibleplugin.com/open.php) |
| Report a security problem | Follow [SECURITY.md](SECURITY.md). Please don't open a public issue. |
| Report a bug you've confirmed | [Open an issue](https://github.com/Reaching-Asia-Inc/The-Bible-Plugin/issues/new/choose) using the bug report form |
| Suggest a feature | [Open an issue](https://github.com/Reaching-Asia-Inc/The-Bible-Plugin/issues/new/choose) using the feature request form |
| Volunteer for testing or technical support | The [Get involved](https://support.thebibleplugin.com/get-involved/) page |
| Contribute code or documentation | Read on |

## Contributing code or documentation

1. **Start with an issue.** For anything bigger than a small fix, open or comment on an issue first so we can agree on the approach before you put in the work.
2. **Fork the repository** and create a branch from `main` with a short, descriptive name, for example `fix/popover-mobile-tap`.
3. **Set up your environment** with the [development guide](docs/DEVELOPMENT.md).
4. **Keep the change focused.** One fix or feature per pull request.
5. **Follow the WordPress coding standards.** Run `npm run phpcs` and fix what it reports.
6. **Add or update tests** for what you change, and make sure the existing tests pass.
7. **Open a pull request** against `main` and fill in the template. The automated checks must pass before it can be merged.

### Sign off your commits

By contributing, you agree that your contribution is licensed under the project's license, the [GNU General Public License, version 2 or later](LICENSE), and that you have the right to submit it. To confirm this, sign off each commit with the [Developer Certificate of Origin](https://developercertificate.org/), by committing with `git commit -s`. This adds a line like:

```
Signed-off-by: Your Name <you@example.com>
```

### What we look for

- Security first: escape output, sanitize input, check capabilities and nonces. The plugin runs on many public sites.
- Bible text, copyright notices and translation choices are handled with care, and the terms of the Bible APIs we use are respected.
- New user-facing text is translatable, using the `scripture-reader` text domain.
- Changes work on PHP 7.4 and current PHP versions, and on WordPress 6.3 and later.

## Code of conduct

Everyone taking part in this project is expected to follow our [Code of Conduct](CODE_OF_CONDUCT.md).
