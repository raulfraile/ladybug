# Upgrading from 1.x to 2.0

Ladybug 2 requires PHP 8.4. The helpers (`ld()`, `ldd()`...) and the basic use of `Ladybug\Dumper` are the same.

## Packages

These packages are now part of Ladybug or are not needed, and can't be installed with it:
`ladybug-theme-modern`, `ladybug-plugin-extra` and `ladybug-helpers`. LadybugBundle works only with version 1.

## Removed

- **Themes**: `ladybug_set_theme()`, `Dumper::setTheme()`, `Dumper::getTheme()` and the option `theme`.
- **Plugins**: custom metadata and types can't be registered. Custom inspectors can, but the interface is different. See
  the [documentation](doc/usage.md#custom-inspectors).
- `Dumper::setCallLineFileCallback()` and the option `extra_helpers`. Use `Dumper::registerHelper()` or
  `Dumper::dumpAt()`.
- The formats `php` and `yaml`, and the inspectors of the removed `mysql` extension.
- Links to the documentation of classes, and their icons.

## Changed

- `Dumper::dump()` always returns a string. In version 1 the console format printed it instead, so add `echo`.
- Classes such as `Ladybug\Format\JsonFormat` are replaced by the enum `Ladybug\Format`. Names such as `'json'` still
  work. `Dumper::getFormat()` returns the enum.
- `Dumper::getOption()` does not accept a default value, and unknown options or invalid values throw an exception.
- The structure of JSON and XML is different: identifiers are not included and names have changed.
- The separator in `Dumper::registerHelper()` is `::` instead of `:`.
