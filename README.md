# Quottos

**Quottos** is a simple Laravel-based application/API for getting random quotes.

Its main goal is to be a clean and practical example of how to build a small API project with Laravel while keeping the codebase easy to understand and learn from.

It also includes a minimal user interface to make it easier to manage quotes.

## Table of Contents

- [Features](#features)
- [Purpose](#purpose)
- [Tech Stack](#tech-stack)
- [Local Installation](#local-installation)
- [Command Line Goodies](#command-line-goodies)
- [Technical specifications](#technical-specifications)
- [Contributing](#contributing)
- [License](#license)

## Features

- Get random quotes at any time!
- Minimal UI for managing quotes
- Simple Laravel API structure
- Clean and readable codebase for learning purposes

## Purpose

Quottos was created as a lightweight Laravel API example for developers who want to explore a minimal but well-structured project.

It focuses on simplicity, readability, and a pleasant developer experience instead of unnecessary complexity.

## Tech Stack

- Laravel
- Livewire
- Flux UI
- Tailwind CSS

## Local Installation

> **Requires [PHP 8.4+](https://php.net/releases/)**.\
> **Requires [Node.js 22+](https://php.net/releases/)**.

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
npm install
npm run build

composer dev
```

or

Use the setup script
```bash
composer setup

composer dev
```

### Command Line Goodies

Update the project requirements
```bash
composer update:requirements
```

Clear and rebuild application caches
```bash
composer cache:clear
```

Run the code formatter
```bash
composer lint
```

Check formatting without modifying files
```bash
composer test:lint
```

Run the test suite
```bash
composer test
```

## Technical Specifications

This project follows a few important technical conventions:

- The API should comply with the **[JSON:API](https://jsonapi.org/)** specification
- Endpoints should return consistent resource structures
- Error responses should use a standardized format

## Contributing

Contributions are welcome.  
Please read [CONTRIBUTING.md](CONTRIBUTING.md) before submitting a pull request.

## License

**Quottos** was created by **[Diogoagc](https://github.com/diogoagc)** under the **[Creative Commons Attribution-NonCommercial 4.0 International License](https://creativecommons.org/licenses/by-nc/4.0/)**.
You are free to use, share, and adapt this project for **non-commercial purposes** as long as proper credit is given.
