=== Customer Experience Feedback ===
Contributors: lucasalvarado
Tags: feedback, customer experience, rating, form, survey
Requires at least: 5.0
Tested up to: 6.4
Stable tag: 4.5
Requires PHP: 7.2
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

A simple and elegant customer feedback form with star rating system, optional details collection, and email notifications.

== Description ==

Customer Experience Feedback is a lightweight WordPress plugin that allows you to collect customer feedback through a beautiful star rating system. The plugin includes:

* 5-star rating system with smooth animations
* Optional feedback form with name, email, phone, and comments
* File attachment support (JPG, PNG, PDF, DOC, DOCX)
* Email notifications for new feedback
* Configurable redirect URLs for high ratings
* Mobile-responsive design
* Character counter for feedback text
* Rate limiting to prevent spam
* Security measures including nonce verification and input sanitization

= Installation =

1. Upload the plugin files to the `/wp-content/plugins/customer-experience-feedback` directory, or install the plugin through the WordPress plugins screen directly.
2. Activate the plugin through the 'Plugins' screen in WordPress
3. Use the Settings->Feedback Settings screen to configure the plugin
4. Use the shortcode `[ce_feedback_form]` to display the feedback form on any page or post

= Frequently Asked Questions =

= Does this plugin require any special configuration? =

No, the plugin works out of the box. However, you can configure notification emails and redirect URLs in the settings page.

= Can I customize the appearance of the form? =

Yes, the plugin includes CSS that you can override in your theme's stylesheet.

= Is there a limit to how many feedback submissions a user can make? =

Yes, there is a rate limit of 5 submissions per hour per IP address to prevent spam.

= What file types are supported for attachments? =

The plugin supports JPG, PNG, PDF, DOC, and DOCX files with a maximum size of 5MB.

== Changelog ==

= 5.0 =
* Code ready for production

= 4.5 =
* Added rate limiting to prevent spam
* Improved security measures
* Fixed star rating animation
* Added character counter for feedback text
* Enhanced file upload handling

= 4.0 =
* Initial release

== Upgrade Notice ==

= 4.5 =
This version includes important security improvements and bug fixes. Please upgrade to ensure the best experience for your users.

== Screenshots ==

1. Feedback form with star rating
2. Settings page
3. Email notification example 