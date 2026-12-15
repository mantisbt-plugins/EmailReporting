# MantisBT EmailReporting Plugin
Overview
========
The EmailReporting plugin allows you to report an issue and a note in Mantis by sending an email to a particular mail account.

EmailReporting 0.14.0 includes a rule system. It is universal and does not require a mailbox to work. It only depends on MantisBT events so should work for anything that uses these events properly.

Features
========
* Create an issue
* Add notes to an existing issue
* Add attachments
* Filter email accounts
* Rule system

Requirements
============
EmailReporting v0.16.0 and later versions:
------------------------------------------

* MantisBT 2.13.0 or higher
* PHP 8.1 or higher
* PHP 8.3 if you use any of the other mail transport engines besides PEAR.

EmailReporting v0.14.0 - v0.15.1:
------------------------------------------

* MantisBT 2.13.0 or higher
* PHP 8.1 or higher

EmailReporting v0.12.0 - v0.13.0:
------------------------------------------

* MantisBT 2.0.0 or higher
* PHP 8.1 or higher

EmailReporting v0.10.0 - v0.11.0:
-----------------------------------

* MantisBT 1.3.0 until 2.28.4

EmailReporting v0.9.x:
----------------------

* MantisBT 1.2.6 until 1.3.99

Optional:
---------

* PHP 7.0 is supported from EmailReporting 0.9.2 and higher
* PHP 7.1 is supported from EmailReporting 0.10.0 and higher
* PHP 8.0-8.5 is supported from EmailReporting 0.11.0 and higher
* PHP 8.6 is supported from EmailReporting 0.16.0 and higher

EmailReporting v0.8.4 and earlier versions:
-------------------------------------------

* MantisBT 1.2.0 until 1.2.5

All versions:
-------------

* Ability to set scheduled / cron jobs on the webserver
* /api/soap/mc_file_api.php is required for EmailReporting to function properly

Download
========

The stable releases can be downloaded from the GitHub downloads page: https://github.com/mantisbt-plugins/EmailReporting/releases

The development versions are not meant for production environments. Use at your own risk

Composer
========
EmailReporting 0.12.0 and later versions make use of Composer.
This is not important if you download from the [releases](https://github.com/mantisbt-plugins/EmailReporting/releases) page.
Otherwise you will need to install the Composer dependencies yourself using:
```
composer install
```

Includes thirdparty packages through Composer
=============================================
* [Composer](https://getcomposer.org/)

PEAR
----
* [core pear files (pear.php)](https://pear.php.net) -> Fork: [pear/pear-core-minimal](https://packagist.org/packages/pear/pear-core-minimal)
* [Auth_SASL](https://pear.php.net/package/Auth_SASL) -> Fork: [SL-Gundam/Auth_SASL](https://github.com/SL-Gundam/Auth_SASL)
* [Mail_mimeDecode](https://pear.php.net/package/Mail_mimeDecode) -> Fork: [SL-Gundam/Mail_mimeDecode](https://github.com/SL-Gundam/Mail_mimeDecode)
* [Net_IMAP](https://pear.php.net/package/Net_IMAP) -> Fork: [SL-Gundam/Net_IMAP](https://github.com/SL-Gundam/Net_IMAP)
* [Net_POP3](https://pear.php.net/package/Net_POP3) -> Fork: [SL-Gundam/Net_POP3](https://github.com/SL-Gundam/Net_POP3)
* [Net_Socket](https://pear.php.net/package/Net_Socket) -> Fork: [SL-Gundam/Net_Socket](https://github.com/SL-Gundam/Net_Socket)

Libraries
---------
* [PHP Simple HTML DOM Parser](http://sourceforge.net/projects/simplehtmldom/) -> Fork: [php-core/simplehtmldom](https://packagist.org/packages/php-core/simplehtmldom)
* [pixel418/markdownify](https://packagist.org/packages/pixel418/markdownify) -> Fork: [SL-Gundam/Markdownify](https://github.com/SL-Gundam/Markdownify)
* [willdurand/email-reply-parser](https://packagist.org/packages/willdurand/email-reply-parser) -> Fork: [SL-Gundam/EmailReplyParser](https://github.com/SL-Gundam/EmailReplyParser)
* [qualityunit/tnef-decoder](https://packagist.org/packages/qualityunit/tnef-decoder)
* [firebase/php-jwt](https://packagist.org/packages/firebase/php-jwt)
* [google/auth](https://packagist.org/packages/google/auth)
* [guzzlehttp/guzzle](https://packagist.org/packages/guzzlehttp/guzzle)
* [phpseclib/phpseclib](https://packagist.org/packages/phpseclib/phpseclib) - We require phpseclib3. firebase/php-jwt does not support phpseclib4 just yet.

Plus any dependencies these packages require.

Optional libraries
------------------
These are located in a second composer repository in /EmailReporting/core/Mail/
* [directorytree/imapengine](https://packagist.org/packages/directorytree/imapengine)
* [horde/imap_client](https://packagist.org/packages/horde/imap_client)
* [webklex/php-imap](https://packagist.org/packages/webklex/php-imap)
* [zetacomponents/mail](https://packagist.org/packages/zetacomponents/mail)

Plus any dependencies these packages require.

Source code
-----------
EmailReporting plugin is hosted in GitHub along with other MantisBT plugins. GitHub URL: https://github.com/mantisbt-plugins/EmailReporting

Support
========
Documentation
-------------
https://www.mantisbt.org/wiki/doku.php/mantisbt:plugins:emailreporting

Forum
-----
Please use forum to get help in installing and using EmailReporting plugin. Visit [EmailReporting Forum](https://www.mantisbt.org/forums/viewforum.php?f=13)

Bug Tracker
-----------
To report an issue or feature request for EmailReporting plugin, visit [Mantis BugTracker - EmailReporting project](http://www.mantisbt.org/bugs/set_project.php?project_id=10). (Make sure that you select the correct project from the drop-down)
