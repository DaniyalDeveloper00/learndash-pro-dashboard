# LearnDash PRO Dashboard — Changelog

## 2.6.0
* **Reports (ProPanel style):** overview block on the admin / leader dashboard, Course / User / Group / Activity / Progress-chart / Export tabs, filters (course, group, student, dates, activity type), sortable tables, SVG charts, CSV export that follows the filters. Leaders only see their own groups, courses and learners.
* **Learner progress:** status donut (not started / in progress / completed), 30-day activity chart, "My Progress" page (time spent, quiz average, last activity per course, activity log). Also shown to leaders/admins inside the learner popup.
* **Content from the frontend:** Courses, Lessons, Topics, Quizzes (edit / attach), Questions, Certificates, course builder (add / attach / reorder / remove steps), featured image, taxonomies. Group Leaders can manage only their own content when enabled in LD Dashboard > Settings.
* **Taxonomies as sidebar tabs:** every LearnDash taxonomy gets its own collapsible tab (admin).
* **Assignments & essays**, Orders & Coupons (read only).
* **Notifications:** bell with unread badge in the top bar, notifications page, automatic notices from LearnDash events, "send notification" form for admins / leaders.
* **Memberships:** manage plans (existing `ld_membership_plan` post type, unchanged) from the dashboard, Subscriptions (grant / activate / extend / cancel), company plans with employee seat limits, seat requests with admin approval, member page for leaders / learners, daily expiry job.
* Sidebar is grouped into collapsible sections; URL hash restores the last page.
* AJAX layer is now extensible (`lddash_ajax_actions`, `lddash_student_actions`, `lddash_modal_{name}` filters).

## 2.5.0
Phase 1 (dashboards, groups, learners, leaders, plans post type, course pricing box).


## 2.6.2
- Added an Achievements tab to Admin, Group Leader, and Learner dashboards.
- Displays the signed-in user's earned LearnDash achievements and points using official LearnDash Achievements shortcodes when the add-on is active.
- Adds course-points fallback and an achievement leaderboard when supported by the installed LearnDash components.
- Existing dashboard features, settings, styles, and shortcodes remain unchanged.

## 2.6.3
- Added a dedicated WooCommerce parent menu with Orders and Subscriptions child tabs for administrators, group leaders and learners.
- Orders use WooCommerce order APIs; administrators see store orders and other users see only their own orders.
- Subscriptions use the official WooCommerce Subscriptions APIs; customer view/manage links use the native My Account endpoint.
- Tabs display a clear dependency message when WooCommerce or WooCommerce Subscriptions is inactive.

## 2.7.0
- New **LD Dashboard > Settings > Dashboard Tabs**: per role (Administrator / Group Leader / Learner) turn parent tab groups and each child tab ON or OFF. Parent OFF hides the whole group; child OFF hides only that tab. Hidden tabs cannot be opened through URL or AJAX.
- Default is everything ON, so existing sites look exactly the same until you save changes.
- If the Dashboard tab is hidden, the first visible tab opens at start.
- Learner menu: the WooCommerce group is now listed last so Membership / Notifications / My Profile stay as normal top-level tabs and are not swallowed by it.

## 2.7.2
- Fix: Dashboard Tabs choices were not saved (form field name did not match the registered option). Now saved and shown correctly.

## 2.7.3
- **Excel export:** every "Export CSV" button now has an "Export Excel" button next to it (Reports tabs, Export tab, group rows, Quiz Results). Downloads a real `.xlsx` file (bold frozen header row, auto column widths) that follows the same filters and permissions as the CSV. No extra library or PHP extension needed. CSV export is unchanged.
- **Quiz result details:** every row in the quiz result tables (Admin / Group Leader "Quiz Results" page, learner "Quiz Results" page, dashboard recent results and the learner popup) has a **View** button. The popup shows score, percentage, result, points, time spent and dates, plus every question with the learner's answer, correct / incorrect status, points, hints used and time taken (needs LearnDash "Statistics" enabled on the quiz; otherwise the summary is shown with a note).
- Access rules: learners can only open their own attempts (and do not see the correct answers they missed), Group Leaders only attempts of learners in their own groups, Administrators all attempts. Opened from the learner popup, a "Back to learner" button is shown.
- New files: `frontend/export.php`, `frontend/quiz-detail.php`. Existing actions, settings and shortcodes are unchanged.

## 2.7.4
- **WooCommerce Orders / Subscriptions:** the "View" button now opens a popup on the dashboard instead of leaving to the WooCommerce / wp-admin page. The popup shows status, dates, totals, items, billing / shipping details and (for subscriptions) billing period, next / last payment, end date and related orders. A button inside the popup still opens the full WooCommerce page in a new tab for actions such as pay, cancel or edit.
- Access rules unchanged: administrators can open any order or subscription, everyone else only their own.

## 2.8.0
- **Translation ready:** every label, button, message, placeholder and confirmation in the plugin (admin settings, dashboard, popups, notifications, memberships, WooCommerce tabs, JavaScript messages) now goes through WordPress translation (text domain `ld-pro-dashboard`, folder `languages/`). English output is unchanged.
- **Spanish included:** `languages/ld-pro-dashboard-es_ES.po/.mo` (819 strings, with correct singular/plural forms). Set the site (or the user's profile) language to Spanish and the plugin switches automatically. Other Spanish locales (es_MX, es_AR, es_CO, ...) use the bundled Spanish if they have no file of their own.
- **Other languages:** use `languages/ld-pro-dashboard.pot` with Loco Translate, Poedit or WPML String Translation; save the `.mo/.po` as `ld-pro-dashboard-{locale}.mo` in `languages/` (or in `wp-content/languages/plugins/`).
- **Settings > Global Texts:** the seven editable texts keep whatever you typed. Texts you never changed (or that still equal the English default) now follow the site language.
- Counts use proper plural forms (1 learner / 2 learners, 1 seat / 2 seats) and sentences with names or numbers are translatable as a whole, so word order can differ per language.
- Author name changed to Dany (plugin header, description and translation files).

## 2.9.0
- **Group seats on the dashboard:** group leaders now see seats bought, seats used and seats left: two new tiles on their Dashboard, a seat line and pill on each group in "My groups", seat figures on the Groups page cards, and a "Group seats" panel in the group popup. A red pill shows when a group has more learners than seats.
- Where the seat total comes from: (1) this plugin's company membership plan, as before; (2) a number the administrator sets for the group (dashboard group popup, or the new "Dashboard seats" box on the LearnDash group edit screen); (3) otherwise WooCommerce: the quantity of every completed / processing order placed by one of the group's leaders for a product linked to the group (LearnDash WooCommerce "Related groups"), minus refunds. Cached and refreshed automatically when an order changes.
- Group leaders do not use a seat. Display only: adding learners is not blocked by these seats.
- New file: `frontend/seats.php`. Spanish translation updated.

## 2.9.1
- Seats are now always visible on the frontend dashboard, also for groups that have no seat total yet (shown as "—"): a "Seats used / Seats left" row on every card of the Groups page, "Seats bought / Seats left" tiles on the group leader dashboard, and the "Group seats" panel on the Overview tab of the group popup (moved there from the Members tab). Administrators set a group's total seats in that panel.

## 2.9.2
- Group cards and the group popup now show three seat boxes: Total seats, Seats used and Seats left (total was only shown inside "used" before).

## 2.9.3
- **Automatic seats from the organization product:** new tick box "Sells LearnDash group seats" on the WooCommerce product (General tab). The quantity bought on paid orders (completed / processing, minus refunds) is added as seats to the buyer's group automatically, including later top-up purchases and guest checkouts (matched by billing email). If the buyer leads several groups, each order goes to the group created right after it (or, for a top-up, the newest group) and is saved on the order so it never moves. Admin-set totals still override.

## 2.9.4
- Admin-only "Seat check" in the group popup (Overview tab): lists the group leaders' WooCommerce orders (any status) with product, quantity, "Sells seats" tick, Related groups and the group each order was counted for, plus seat / limit values stored by other plugins. Admins always see a fresh seat count.

## 2.9.5
- Seat check also lists Groups Plus / team / organization fields of the group and of its parent organization, to find where Groups Plus stores seats.

## 2.10.0
- **LearnDash Groups Plus seats, automatic:** the dashboard now reads the seat total Groups Plus stores (`number_of_licenses`, written by every organization / team / add-seats purchase), with the same rules Groups Plus uses: a pool on the organization shared by all its teams, or the team's own seats when it was bought through WooCommerce; seats used across the teams, with the "Team leaders use seats" setting and leaders to exclude. Shown on group cards, the group popup and the leader dashboard; a shared organization pool is counted once in the leader's tiles.
- The "Sells LearnDash group seats" product tick box is hidden while Groups Plus is active (Groups Plus sells the seats).

## 2.11.0
- **Registration fields on "New account" (QA #3, 4.23):** the ACF field groups shown on user registration (ACF location "User Form" = Register / Add / All), for example the cédula, are added to the dashboard's New account form and Edit user form, with the same labels, required flags and choices, and saved with ACF so the values land where the registration form saves them. Supported types: text, number, email, URL, textarea, select, radio, checkbox, true/false, date. An identity-number field (cédula, documento, NIT ...) must be unique.
- **Data consent:** New account requires a consent checkbox linking to the Terms and conditions and the Personal data processing policy pages; the date, the confirming user and the source are saved on the account (`lddash_consent_at`, `lddash_consent_by`, `lddash_consent_source`).
- New file: `frontend/acf-fields.php`.

## 2.11.1
- **My Profile:** shows the same ACF registration fields (e.g. cédula) with the user's values, validated and saved with ACF. A learner can fill in an empty identity number; once saved it is read-only for them (admins and group leaders can still correct it in Edit user).
- Identity-number detection only applies to text / number fields and skips "tipo de documento" style fields.

## 2.12.0
- **My Profile:** learners can always edit their cédula (and every other ACF registration field), also when a group leader filled it in. It must still be unique across accounts.
- **"Add by email" result (QA #4, 4.24):** the result now appears as a box at the top of the group popup's Members tab and stays until closed: learners added, already in the group, emails with no account (with a "Create new learner" button that opens New account for that group), invalid emails, and learners skipped for lack of seats. Green / amber / red by outcome. An empty box gives "Please enter at least one email."
- Quick messages (toasts) now appear at the top centre, above chat bubbles and other widgets, so they are never hidden.
