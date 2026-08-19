# Admin Login Styles

An Omeka S module that restyles the admin login screen.

Omeka S renders login, forgot-password and create-password through a
stripped-down layout that no site theme touches. That is a reasonable decision —
those pages exist before a site has been chosen, so there is no theme to apply —
but the effect is that the first screen anyone sees is the only one that cannot
be branded.

This module styles those three pages and does nothing else.

## Features

- A white card layout for the login form, in place of Omeka's default
- Fixes Chrome's yellow autofill overlay on the username and password fields
- Hides the "Powered by Omeka S" footer line
- Covers forgot-password and create-password, not just the login form

## Installation

1. Copy the `AdminLoginStyles` directory into your Omeka S `modules/` directory.
2. In the Omeka S admin, go to **Modules**, find **Admin Login Styles**, and
   click **Install**.

## Requirements

- Omeka S 4.0 or higher

## Adjusting the styling

Edit `asset/css/login.css`. Colours are currently written into the stylesheet.

## License

GPL-3.0-or-later, matching Omeka S itself.
