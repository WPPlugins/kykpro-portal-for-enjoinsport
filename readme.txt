=== Kyk.pro Portal for EnJoinSport ===
Contributors: kykrocks13
Tags: sports, competitions, calendar, registration, athletes
Requires at least: 5.3
Tested up to: 7.1
Requires PHP: 7.3
Stable tag: 1.4.6
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html

Add athlete accounts and a competition calendar to your sports organization's WordPress site using EnJoinSport.

== Description ==

Athletes can register, sign in, reset their password and update their profile on your site. EnJoinSport manages the athlete accounts. The calendar shows competition dates, venues and classes. Visitors can filter by year, month and region. Administrators can limit the calendar to a class and export organization records to XLSX or PDF. Export requires the mbstring and zlib PHP extensions.

Use the Shortcode block in the WordPress editor to place a feature on an existing page:

* `[enjoin_account]` displays the athlete portal.
* `[enjoin_login]` displays sign-in.
* `[enjoin_register]` displays registration.
* `[enjoin_reset_password]` displays the new-password form. Publish it at `/reset-password/` to receive visitors following their recovery email. The athlete portal provides the initial email request.
* `[enjoin_events]` displays the competition calendar.

Example: `[enjoin_events class="Крейсерская яхта ORC" region="Волгоградская область" period="year"]`. Use the exact class and region names from EnJoinSport. The region is an initial selection that visitors can change. Omit the class to show all available classes. Omit the period to start with the current month.

Developed by [Kyk.pro](https://kyk.pro/). The screenshots show the ORC class association website. A Russian guide is included in readme-ru.txt.

== Installation ==

1. Install and activate the plugin.
2. Request partner access from info@enjoinsport.ru. Supply your organization name and the domains for your public site and any test site. EnJoinSport verifies the organization and site before issuing credentials.
3. In the EnJoinSport settings in WordPress, save the public partner key for the forms and calendar. Add the separate organization API token if administrators will work with organization records. Use HTTPS for the site and API.
4. Open the EnJoinSport guide in the dashboard and use its page creation button, or add the shortcodes to pages yourself.
5. Open the calendar as a visitor and select a competition. Use a test athlete account to check sign-in. The connection test in settings checks the organization's server API token.

== External services ==

EnJoinSport hosts the competition database, athlete identity service and partner records. Registering your organization and entering its credentials enables requests to the platform.

* Browser widgets: when someone opens a page with a configured widget, their browser loads the SDK from cdn.enjoinsport.ru and the widget stylesheet from enjoinsport.ru. The platform receives ordinary connection information such as the visitor's IP address, the site origin and the public partner key. The calendar requests the selected dates, sport class and region. On submission of a form, EnJoinSport receives the entered fields, such as the email and password for sign-in, email to request a recovery link, the recovery credential and new password to complete the reset, or contact details, date of birth and, where applicable, parent or guardian information for a profile. Its SDK manages the athlete's browser session.
* Organization API: when an authorized user reads or saves records, WordPress sends the organization token, request parameters and relevant record fields to api.enjoinsport.ru, or to the HTTPS API address configured by the administrator. Records can include competitions, applications, athletes, organizations, equipment, document details, payments and insurance. Using the token request in settings sends the entered partner credentials to the configured endpoint.
* Local storage: WordPress stores connection settings, cached API responses, local portal records and diagnostic logs. The form load monitor reports timing, a random load identifier, widget type and outcome to this WordPress site. It keeps up to 200 slow-load or error records. Passwords and form contents are excluded from this log. A salted IP hash is used for temporary rate limiting.

[API and widget terms of use](https://enjoinsport.ru/terms) | [EnJoinSport API reference](https://enjoinsport.ru/docs) | [Personal data policy](https://enjoinsport.ru/consent/personal-data) | [Data transfer consent for partner access applications](https://enjoinsport.ru/consent/data-transfer).

== Frequently Asked Questions ==

= Which credentials do I need? =
The public key enables widgets on the domain registered with EnJoinSport. The private token authenticates server requests for your organization. Enter it only in the plugin settings.

= Does athlete registration create a WordPress user? =
Registration through the partner widget creates an account on EnJoinSport. Sites with previously linked WordPress accounts can still use their existing athlete and organizer features.

= How do I switch from the earlier enjoinsport-api plugin? =
If you tested the directory preview through 1.4.4, deactivate that preview, leave its files installed and activate this edition. Both use the same settings.

Back up your site and database. Deactivate the earlier plugin before enabling this edition and leave the earlier plugin installed. On first load, the directory edition imports existing settings and page IDs. Shortcodes and previously linked athlete accounts continue to work.

= Where can I check slow form loads? =
Open the form loading log in the EnJoinSport dashboard menu. It records timings and outcomes. If a widget is unavailable, check the domain and widget permissions for your public key with the provider.

== Screenshots ==

1. Athlete sign-in, with registration and password recovery links.
2. Athlete registration.
3. Monthly competition calendar with dates, classes and venues.
4. Competition details opened from the calendar.
5. Administrator guide to connecting an organization and placing forms.
6. Settings for the public widget key and private organization API token.

== Changelog ==

= 1.4.6 =
* Added the second step of password recovery at /reset-password/.

= 1.4.5 =
* Updated the plugin name to Kyk.pro Portal for EnJoinSport.

= 1.4.4 =
* Added the localized plugin name and service terms. Improved validation of organization records and retained settings from the earlier edition.
* Document forms save document details and can open files already linked by the platform.

= 1.4.3 =
* Added an all-year calendar view with monthly and regional filters.

= 1.4.2 =
* Added Russian listing copy and installation instructions.

= 1.4.1 =
* Added initial class and region filters to the calendar shortcode.

= 1.4.0 =
* Prepared the directory edition with an administrator guide, page setup and updated export libraries.
