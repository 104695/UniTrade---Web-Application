# UniTrade — Student Second-hand Marketplace

UniTrade is a Web Programming group project for UNIMAS. Students can buy and sell second-hand items, while administrators review listings before they appear in the catalogue.

## Live Website

[Open UniTrade](https://unitradeunimas.alwaysdata.net/)

## Features

- Student registration and login
- Product listings, search, category filters, and item details
- Shopping cart, checkout, simulated payment, and order tracking
- Admin listing approval and review history

## Run Locally with XAMPP

1. In GitHub, click **Code → Download ZIP**.
2. Extract the project into your XAMPP `htdocs/UniTrade` folder. Check that `index.php` is directly inside `UniTrade`.
3. Start **Apache** and **MySQL** in the XAMPP Control Panel.
4. Open `http://localhost/phpmyadmin/` and create a database named `unitrade_integrated`.
5. Select that database and import `database/schema.sql`. If `database/demo-data.sql` is included and you want sample data, import it afterwards.
6. Check `config/db.php` if your local MySQL settings differ from the defaults.
7. Open `http://localhost/UniTrade/` in your browser.

## Technology

PHP, MySQL/MariaDB, HTML, CSS, and JavaScript.
