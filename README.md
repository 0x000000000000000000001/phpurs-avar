# AVar

> PHPurs library: see the [PHP library development guide](https://github.com/0x000000000000000000001/phpurs/blob/main/docs/libraries.md) for FFI conventions and test commands. Run tests with `spago fetch && phpurs --spago-test --main Test.Main --output output --bundle && php output/Test.Main/main.mod.php`.

[![CI](https://github.com/purescript-contrib/purescript-avar/workflows/CI/badge.svg?branch=main)](https://github.com/purescript-contrib/purescript-avar/actions?query=workflow%3ACI+branch%3Amain)
[![Release](https://img.shields.io/github/release/purescript-contrib/purescript-avar.svg)](https://github.com/purescript-contrib/purescript-avar/releases)
[![Pursuit](https://pursuit.purescript.org/packages/purescript-avar/badge)](https://pursuit.purescript.org/packages/purescript-avar)
[![Maintainer: garyb](https://img.shields.io/badge/maintainer-garyb-teal.svg)](https://github.com/garyb)

Low-level interface for asynchronous variables.


## PHP runtime development

`src/Effect/AVar.php` implements the mutable queues and the PureScript FFI. Queue cells support canceling an individual pending operation without reordering the remaining callbacks. `drainVar` processes pending puts, readers and takers; its reader count is captured before callbacks run so readers added during a callback wait for the next iteration.

The FFI is embedded in generated PHP modules. Keep its queue helpers in the same file, and preserve callback order when changing the drain loop. Callback exceptions propagate to the caller.

Run `php test/ffi.php` for queue, cancellation and killed-variable checks, or `bin/test` for the full PureScript-to-PHP suite.

## Installation

Install `avar` with [Spago](https://github.com/purescript/spago):

```sh
spago install avar
```

## Quick start

The quick start hasn't been written yet (contributions are welcome!). The quick start covers a common, minimal use case for the library, whereas longer examples and tutorials are kept in the [docs directory](./docs).

## Documentation

`avar` documentation is stored in a few places:

1. Module documentation is [published on Pursuit](https://pursuit.purescript.org/packages/purescript-avar).
2. Usage examples can be found in [the test suite](./test).

If you get stuck, there are several ways to get help:

- [Open an issue](https://github.com/purescript-contrib/purescript-avar/issues) if you have encountered a bug or problem.
- Ask general questions on the [PureScript Discourse](https://discourse.purescript.org) forum or the [PureScript Discord](https://purescript.org/chat) chat.

## Contributing

You can contribute to `avar` in several ways:

1. If you encounter a problem or have a question, please [open an issue](https://github.com/purescript-contrib/purescript-avar/issues). We'll do our best to work with you to resolve or answer it.

2. If you would like to contribute code, tests, or documentation, please [read the contributor guide](./CONTRIBUTING.md). It's a short, helpful introduction to contributing to this library, including development instructions.

3. If you have written a library, tutorial, guide, or other resource based on this package, please share it on the [PureScript Discourse](https://discourse.purescript.org)! Writing libraries and learning resources are a great way to help this library succeed.
