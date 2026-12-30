# Changelog

## 2.2.0 (2026-12-30)

- Only the relevant data of dates, SPL data structures, closures and other classes included in PHP is shown, instead of all
  their constants and methods. To show everything, set the new option `summaries` to `false`
- Exceptions show their message, location, trace without arguments, and the previous exceptions
- Added support for date intervals and periods, `SplFileInfo`, DOM nodes, SimpleXML, PDO, generators, weak references and
  reflection
- Inspectors can return a `SummaryNode`, which replaces the properties, methods and constants of the object
- The HTML of long lists is about 40% smaller, with the same look. If you have your own styles for the classes `lb-block`, `lb-head`,
  `lb-label` or `lb-key`, which no longer exist, you need to change them
- Secrets are also hidden inside nested lists of inspectors
- Fixed: objects of some classes, such as `SimpleXMLElement`, could not be dumped if their constructor was not called

## 2.1.0 (2026-12-30)

- Passwords, tokens, API keys and similar values are hidden. To show them, set the new option `hide_secrets` to `false`
- Long strings and arrays are cut. The limits are the new options `max_string_length` (10,000 characters) and `max_items`
  (1,000 per array), where `0` means no limit
- Objects that appear several times in a dump have a number, e.g. `object(User) #1` (`html`, `console` and `text`)
- The HTML format has dark colours if the system prefers them
- The package no longer includes tests, documentation nor examples
- Fixed: the location was wrong if PHP itself called the helper, e.g. `array_map('ld', $items)`
- Fixed: `ldd()` and `ldcd()` terminated the script even if Ladybug was silenced (raulfraile/LadybugBundle#67)

## 2.0.1 (2026-12-24)

- In HTML, classes and enums have a link to open them in the editor, if `xdebug.file_link_format` is set (#4)
- Links have the logo of the editor
- Added the option `backtrace`, to show the calls that led to the dump (#57)
- Fixed: `xdebug.file_link_format` was ignored if the Xdebug extension was not loaded
- The development version of `main` is `2.0.x-dev`

## 2.0.0 (2026-12-24)

See the [upgrade guide](UPGRADE-2.0.md).

- Requires PHP 8.4
- Removed all the dependencies, themes and plugins
- Integrated the helpers and the inspectors of `ladybug-plugin-extra`
- Added the `toon` and `llm` formats
- Added `Dumper::dumpAt()`, to choose the location shown
- Added `Dumper::addInspector()` and `Dumper::setInspectors()`, to show your own classes as you want
- JSON and XML do not need additional packages
- Removed the format `yaml` and the links to the documentation of classes
- New HTML output based on the "modern" theme, without iframes nor JavaScript
- Support for enums, property hooks, lazy objects, uninitialized properties and all kinds of types
- Added inspectors for dates, closures, `ArrayObject`, `SplFixedArray`, `SplObjectStorage`, `SplPriorityQueue` and
  the new DOM classes
- Dynamic properties and private properties of parent classes are shown
- Recursion is detected
- Fixed: dumping an `SplHeap` removed its elements
- Fixed: control characters were sent to the terminal
