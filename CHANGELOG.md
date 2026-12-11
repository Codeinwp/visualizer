##### [Version 4.0.13](https://github.com/Codeinwp/visualizer/compare/v4.0.12...v4.0.13) (2026-12-11)

- Fixed the block editor sidebar tabs showing without spacing
- Enhanced security
- Updated dependencies

##### [Version 4.0.12](https://github.com/Codeinwp/visualizer/compare/v4.0.11...v4.0.12) (2026-11-25)

- Fixed chart creation through the upsert-chart ability
- Fixed rendering of block charts inside editor iframe
- Updated dependencies

##### [Version 4.0.11](https://github.com/Codeinwp/visualizer/compare/v4.0.10...v4.0.11) (2026-11-15)

- Added a Help panel to make it easier to contact support and find answers
- Enhanced security
- Updated dependencies

##### [Version 4.0.10](https://github.com/Codeinwp/visualizer/compare/v4.0.9...v4.0.10) (2026-10-26)

- Fixed queue cleanup to skip actions another process removed or failed.
- Improved compatibility with newest PHP versions
- Updated dependencies

##### [Version 4.0.9](https://github.com/Codeinwp/visualizer/compare/v4.0.8...v4.0.9) (2026-09-30)

- Fixed scheduled chart updates crashing on WordPress versions before 5.5.
- Fixed the Visualizer readme with the current version and recent changelog entries.
- Added AI agent support: let AI assistants read and change your Visualizer charts and settings.
- Fixed database chart refreshes stopping after an interrupted run.
- Improved Visualizer guidance for finding scheduled database refresh actions.
- Updated dependencies
- Added AI agent support: let AI assistants read and change your Visualizer charts and settings.

##### [Version 4.0.8](https://github.com/Codeinwp/visualizer/compare/v4.0.7...v4.0.8) (2026-09-11)

- Fixed an error usage of a chart's settings were stored as a string instead of an array.
- Update dependencies
- Fixed frontend chart failures when saved series settings are invalid.
- Fixed script execution from saved JSON chart credentials. Thanks Yaswanth Reddy Sunkara for the report.
- Updated dependencies

##### [Version 4.0.7](https://github.com/Codeinwp/visualizer/compare/v4.0.6...v4.0.7) (2026-07-30)

- Fixed charts using a database source saving the results of the previous query, so a saved chart no longer differs from the data shown in the editor.
- Updated dependencies
- Enhanced security — fixed unauthorized chart_data REST access.

##### [Version 4.0.6](https://github.com/Codeinwp/visualizer/compare/v4.0.5...v4.0.6) (2026-07-22)

- Fixed scheduled imports from remote CSV files so charts continue to refresh automatically in the background.
- Fixed an issue where charts using lazy rendering could remain blank when their scripts finished loading in the wrong order.
- Improved the overall security of the product. Thanks to **creeper_kirby** for responsibly reporting the issue.
- Updated dependencies.

##### [Version 4.0.5](https://github.com/Codeinwp/visualizer/compare/v4.0.4...v4.0.5) (2026-07-10)

- Enhanced security

##### [Version 4.0.4](https://github.com/Codeinwp/visualizer/compare/v4.0.3...v4.0.4) (2026-06-30)

- Enhanced security

##### [Version 4.0.3](https://github.com/Codeinwp/visualizer/compare/v4.0.2...v4.0.3) (2026-06-09)

- Improved layout compatibility with WP 7.0

##### [Version 4.0.2](https://github.com/Codeinwp/visualizer/compare/v4.0.1...v4.0.2) (2026-05-19)

- Fixed broken candlestick chart
- Updated dependencies
- Enhanced security

##### [Version 4.0.1](https://github.com/Codeinwp/visualizer/compare/v4.0.0...v4.0.1) (2026-03-31)

- Internal update to ensure compatibility and improve system consistency.

#### [Version 4.0.0](https://github.com/Codeinwp/visualizer/compare/v3.11.15...v4.0.0) (2026-03-31)

### New Features
- Introducing AI chart creation powered by D3.js  
- You can now import XLSX files natively  
- The charts library now includes a grid and list view for easier browsing  
- Added a new Elementor widget for displaying Visualizer charts  
- Improved auto-sync reliability by replacing WP-Cron with Action Scheduler  

### Improvements
- Cleaned up legacy block controls in the Block Editor  

### Bug Fixes
- Resolved an issue where lazy charts didn’t render when already in the viewport on page load  
- Fixed a fatal error on servers with broken FTP filesystem configuration  
- Addressed errors occurring in the getCSV method  
- Fixed an intermittent sidebar scroll issue in Chrome  
- Prevented a double clipboard alert when copying  
- Fixed a bubble chart crash on window resize when using named series in manual configuration

##### [Version 3.11.15](https://github.com/Codeinwp/visualizer/compare/v3.11.14...v3.11.15) (2026-03-04)

- Enhanced security

##### [Version 3.11.14](https://github.com/Codeinwp/visualizer/compare/v3.11.13...v3.11.14) (2025-11-28)

- Enhanced security

##### [Version 3.11.13](https://github.com/Codeinwp/visualizer/compare/v3.11.12...v3.11.13) (2025-11-06)

- Enhanced security

##### [Version 3.11.12](https://github.com/Codeinwp/visualizer/compare/v3.11.11...v3.11.12) (2025-09-04)

- Updated dependencies
- Fixed issue with the number format not being applied properly to the last value of the Google chart

##### [Version 3.11.11](https://github.com/Codeinwp/visualizer/compare/v3.11.10...v3.11.11) (2025-05-27)

- Fixed chart rendering on page load with multiple charts
- Updated dependencies

##### [Version 3.11.10](https://github.com/Codeinwp/visualizer/compare/v3.11.9...v3.11.10) (2025-04-16)

- Fixed special characters not rendering correctly in Legend labels
- Updated dependencies

##### [Version 3.11.9](https://github.com/Codeinwp/visualizer/compare/v3.11.8...v3.11.9) (2025-02-13)

- Enhanced security
- Fixed extra column issue with a simple editor

##### [Version 3.11.8](https://github.com/Codeinwp/visualizer/compare/v3.11.7...v3.11.8) (2024-11-13)

- Updated WordPress core tested up to version

##### [Version 3.11.7](https://github.com/Codeinwp/visualizer/compare/v3.11.6...v3.11.7) (2024-11-07)

- Updated dependencies
- Enhanced security

##### [Version 3.11.6](https://github.com/Codeinwp/visualizer/compare/v3.11.5...v3.11.6) (2024-08-30)

- Fixed chart overlapping issue with the Gutenberg editor

##### [Version 3.11.5](https://github.com/Codeinwp/visualizer/compare/v3.11.4...v3.11.5) (2024-07-17)

- Updated promotional links and buttons

##### [Version 3.11.4](https://github.com/Codeinwp/visualizer/compare/v3.11.3...v3.11.4) (2024-07-09)

- Fixed broken link in the Map settings of the Geo Chart
- Fixed the default cron job sync time for data synchronization [PRO]

##### [Version 3.11.3](https://github.com/Codeinwp/visualizer/compare/v3.11.2...v3.11.3) (2024-05-27)

- Fixed the rendering of Visualizer widgets in the Customizer

##### [Version 3.11.2](https://github.com/Codeinwp/visualizer/compare/v3.11.1...v3.11.2) (2024-05-23)

- Fixed Visualizer block widget not loading
- Improved the popup rendering
- Enhanced security

##### [Version 3.11.1](https://github.com/Codeinwp/visualizer/compare/v3.11.0...v3.11.1) (2024-05-14)

- Fixed the permissions of the plans

#### [Version 3.11.0](https://github.com/Codeinwp/visualizer/compare/v3.10.15...v3.11.0) (2024-05-13)

#### Enhancements
- Added a manual data edit feature to the free version of the plugin
- Improved the flow of chart creation
- Added a chart information panel: backend chart title & quick shortcode access
- Line and Pie charts from the ChartJS library are now available for free users, along with library selection and relative images
- Improved wording in onboarding
- Improved workflow for creating charts via the Visualizer Gutenberg block
- Moved chart library selection to the top of the page and showing charts from the available library only
- Unified chart edition (removed duplicated chart settings in block editor)
- Added optional feature usage data
- Enhanced security
- Improved the UI of the database query option (visible database prefix, sample query, autocompleting table names) [PRO]

##### [Version 3.10.15](https://github.com/Codeinwp/visualizer/compare/v3.10.14...v3.10.15) (2024-05-10)

> Things are getting better every day. 🚀

##### [Version 3.10.14](https://github.com/Codeinwp/visualizer/compare/v3.10.13...v3.10.14) (2024-05-10)

> Things are getting better every day. 🚀

##### [Version 3.10.13](https://github.com/Codeinwp/visualizer/compare/v3.10.12...v3.10.13) (2024-04-17)

### Fixes
- **Updated internal dependencies:** Enhanced performance and security.

##### [Version 3.10.12](https://github.com/Codeinwp/visualizer/compare/v3.10.11...v3.10.12) (2024-04-15)

### Fixes
- **Updated internal dependencies:** Enhanced performance and security.

##### [Version 3.10.11](https://github.com/Codeinwp/visualizer/compare/v3.10.10...v3.10.11) (2024-04-01)

### Fixes
- Updated internal dependencies
- Improved E2E testing

##### [Version 3.10.10](https://github.com/Codeinwp/visualizer/compare/v3.10.9...v3.10.10) (2024-03-28)

### Fixes
- Fixed blueprint schema for Live Preview

##### [Version 3.10.9](https://github.com/Codeinwp/visualizer/compare/v3.10.8...v3.10.9) (2024-03-27)

### Fixes
- Visualizer live preview fixed
- Updated internal dependencies

##### [Version 3.10.8](https://github.com/Codeinwp/visualizer/compare/v3.10.7...v3.10.8) (2024-03-14)

### Bug Fixes
- Fix Google chart rendering condition for Classic Plugin
- Changes the speed and position of the loading bar

### Improvements
- Add a Live Preview button for the plugin page on wordpress.org
- Added NPS survey

##### [Version 3.10.7](https://github.com/Codeinwp/visualizer/compare/v3.10.6...v3.10.7) (2024-02-06)

### Fixes
- Rendering charts that are under tabs/hidden containers
- Updated dependencies
- Updated CTA buttons
- Updated UTM campaign links

##### [Version 3.10.6](https://github.com/Codeinwp/visualizer/compare/v3.10.5...v3.10.6) (2024-01-18)

### Fixes
- Enhanced security

##### [Version 3.10.5](https://github.com/Codeinwp/visualizer/compare/v3.10.4...v3.10.5) (2023-12-19)

### Improvements
- **Added chart responsive support**
- **SDK Updates**

### Bug Fixes
- **Fixed chart data filter issue**
- **Fixed animation issue fusion builder**
- **Fixed live import issue with Gutenberg block**
- **Fixed tooltip text rendering issue in ChartJS**
- **Fixed onboarding chart import issue**
- **Removed PHP deprecated function**
- **Fixed compatibility issue with WP VIP**
- **Fixed PHP 8.1 deprecated error**

##### [Version 3.10.4](https://github.com/Codeinwp/visualizer/compare/v3.10.3...v3.10.4) (2023-08-17)

- Updated dependencies
- Updated WordPress version required to 5.2 or higher

##### [Version 3.10.3](https://github.com/Codeinwp/visualizer/compare/v3.10.2...v3.10.3) (2023-06-13)

- Removed branding label

##### [Version 3.10.2](https://github.com/Codeinwp/visualizer/compare/v3.10.1...v3.10.2) (2023-06-05)

- Added About Us page integration
- Updated dependencies

##### [Version 3.10.1](https://github.com/Codeinwp/visualizer/compare/v3.10.0...v3.10.1) (2023-05-24)

- Fixed data tables horizontal scrolling issue
- Added legend position default label text
- Added tooltip default label text
- Fixed Gutenberg block error
- Fixed table chart rendering issue in Gutenberg block
- Fixed compatibility issue with the FSE editor
- Fixed compatibility issue with WP 5.6
- Fixed console error when importing charts from others
- Fixed pagination enable/disable issue
- Fixed editor rows limitation issue

#### [Version 3.10.0](https://github.com/Codeinwp/visualizer/compare/v3.9.7...v3.10.0) (2023-04-04)

- Added a setup wizard onboarding page
- Fixed empty chart issue

##### [Version 3.9.7](https://github.com/Codeinwp/visualizer/compare/v3.9.6...v3.9.7) (2023-03-30)

- Improved chart actions icons
- Updated WordPress core tested up to version

##### [Version 3.9.6](https://github.com/Codeinwp/visualizer/compare/v3.9.5...v3.9.6) (2023-03-20)

- Fixed custom format issue in ChartJS

##### [Version 3.9.5](https://github.com/Codeinwp/visualizer/compare/v3.9.4...v3.9.5) (2023-01-30)

- Improved security by escaping shortcode attribute before render
- Compatibility with PHP 8.2

##### [Version 3.9.4](https://github.com/Codeinwp/visualizer/compare/v3.9.3...v3.9.4) (2023-01-12)

- Fixed the lock of PRO features bypass

##### [Version 3.9.3](https://github.com/Codeinwp/visualizer/compare/v3.9.2...v3.9.3) (2023-01-05)

- Fixed the chart refresh problem when importing from CSV [#970](https://github.com/Codeinwp/visualizer/issues/970)

##### [Version 3.9.2](https://github.com/Codeinwp/visualizer/compare/v3.9.1...v3.9.2) (2022-12-21)

- Fixed Geo chart [PRO] flickering issue
- Added disable legend option for ChartJS chart
- Enhanced security

##### [Version 3.9.1](https://github.com/Codeinwp/visualizer/compare/v3.9.0...v3.9.1) (2022-11-17)

- Fixed PHP error when Polylang plugin is activated [#960](https://github.com/Codeinwp/visualizer/issues/960)

#### [Version 3.9.0](https://github.com/Codeinwp/visualizer/compare/v3.8.1...v3.9.0) (2022-11-10)

- Fixed table chart decimal number issue Decimal Numbers are ignored and not displayed [#955](https://github.com/Codeinwp/visualizer/issues/955)
- Fix the scrollbar issue that happens on WP 6.1 version [WP 6.1] Chart permissions selector is not scrollable [#950](https://github.com/Codeinwp/visualizer/issues/950)
- Fix PHP Warning Warning when copy (frontend action) is enabled [#949](https://github.com/Codeinwp/visualizer/issues/949)
- Compatibility with the WPML translation plugin for translating charts [PRO feature] add support for string translations [#731](https://github.com/Codeinwp/visualizer/issues/731)
- Integration with Woocommerce Data endpoints for creating charts [PRO feature]
- Show new features on chart library page

##### [Version 3.8.1](https://github.com/Codeinwp/visualizer/compare/v3.8.0...v3.8.1) (2022-10-12)


- Change copy shortcode icon to clone a chart We can change copy Short Code icon [#945](https://github.com/Codeinwp/visualizer/issues/945)
- Fix temp file creation issue on instawp selecting the line chart is not working on instawp [#940](https://github.com/Codeinwp/visualizer/issues/940)
- Fix control Type error
- Fixed simple editor scrolling issue
- Fix filter broken layout
- Fix chartJs javascript error when rendering multiple charts

#### [Version 3.8.0](https://github.com/Codeinwp/visualizer/compare/v3.7.12...v3.8.0) (2022-09-21)

- Add data filter support for the charts

##### [Version 3.7.12](https://github.com/Codeinwp/visualizer/compare/v3.7.11...v3.7.12) (2022-09-07)

- Fixed compatibility issue with some themes and plugins [#933](https://github.com/Codeinwp/visualizer/issues/933)

##### [Version 3.7.11](https://github.com/Codeinwp/visualizer/compare/v3.7.10...v3.7.11) (2022-08-30)

- Fix update axis baseline color [#925](https://github.com/Codeinwp/visualizer/issues/925) 
- Update more features images [#926](https://github.com/Codeinwp/visualizer/issues/926)
- Fix update minor grid line field [#924](https://github.com/Codeinwp/visualizer/issues/924) 
- Add new filter for container attributes [#922](https://github.com/Codeinwp/visualizer/issues/922) 
- Fix axis data format issue [#920](https://github.com/Codeinwp/visualizer/issues/920) 
- Chart unique title [#915](https://github.com/Codeinwp/visualizer/issues/915) 
- Fix block back button issue [#930](https://github.com/Codeinwp/visualizer/issues/930) 
- Userguide broken documentation link [#918](https://github.com/Codeinwp/visualizer/issues/918)

##### [Version 3.7.10](https://github.com/Codeinwp/visualizer/compare/v3.7.9...v3.7.10) (2022-07-05)


- Fix watermark/copyright opacity wrong value [#910](https://github.com/Codeinwp/visualizer/issues/910)

##### [Version 3.7.9](https://github.com/Codeinwp/visualizer/compare/v3.7.8...v3.7.9) (2022-06-22)

* Fix branding bad HTML

##### [Version 3.7.8](https://github.com/Codeinwp/visualizer/compare/v3.7.7...v3.7.8) (2022-06-21)

- Add the description field in the pie chart
- Fix Label other is not visible on the pie chart
- Fix the pagination issue in the chart library
- Update dependencies

##### [Version 3.7.7](https://github.com/Codeinwp/visualizer/compare/v3.7.6...v3.7.7) (2022-05-31)

* Harden security by enforcing unescaped urls.

##### [Version 3.7.6](https://github.com/Codeinwp/visualizer/compare/v3.7.5...v3.7.6) (2022-05-26)

- Fix PHP 8.0 or above compatibility issue
- Fix the space missing between the id and class attributes of the charts
- Fix compatibility issue with Ultimate Coupons for WooCommerce Free plugin
- Fix charts placed in accordion (tabs) that do not load properly
- Fix conflict with translation plugins

##### [Version 3.7.5](https://github.com/Codeinwp/visualizer/compare/v3.7.4...v3.7.5) (2022-03-17)

- Fix display long hAxis text issue
- Improve features discoverability.

##### [Version 3.7.4](https://github.com/Codeinwp/visualizer/compare/v3.7.3...v3.7.4) (2022-02-07)

- Fix multiple lazy load charts issue
- Tested up to WordPress 5.9 version

##### [Version 3.7.3](https://github.com/Codeinwp/visualizer/compare/v3.7.2...v3.7.3) (2022-01-19)

- Fix multiple charts lazy rendering issue
- Upgrade jQuery UI core library CDN
- Fix console error when rendering multiple charts
- Keep only Line / Pie / bar / Table charts in free version

##### [Version 3.7.2](https://github.com/Codeinwp/visualizer/compare/v3.7.1...v3.7.2) (2021-12-20)

- Add latest chartJS library support in the bar chart
- Fix horizontal axis showing date format in Bar chart 
- Fix orientation rotate issue in mobile
- CSS performance improvements
- Improve JS performance

##### [Version 3.7.1](https://github.com/Codeinwp/visualizer/compare/v3.7.0...v3.7.1) (2021-11-17)

- [Feat] Allow charts to render in dashboard areas via 3rd party plugins like Dashboard Widgets Suite 
- [Fix] Changing Line Chart series style to dot on some series changes the order of tooltip information
- [Fix] Problem with X-Axis of Line chart on Safari if date/datetime is used as values
- [Fix] Multiple Visualizer charts causing rendering issues (blank page)
- [Fix] Charts are not resizing on landscape view on mobile
- [Fix] Notices/Warnings appear on the front-end if the user is not logged in for some charts
- [Fix] Radar/Spider Chart Tooltip in PRO does not show the data value

#### [Version 3.7.0](https://github.com/Codeinwp/visualizer/compare/v3.6.1...v3.7.0) (2021-10-07)

#### Features
- Add option to enable/disable save the chart image
- Enhanced caching 

#### Fixes
- Fix undefined variable errors when using Gutenberg blocks
- Fix broken chart in iOS and Safari
- Fix custom refresh time support for DB chart
- Fix table placed inside accordion cannot be scrolled down (refreshes all the time) 
- Fix pagination doesn't work in the library 
- Fix HTML entities in JSON break Visualizer Table Chart
- Fix string type columns affect the target of the formatting applied to a number column

##### [Version 3.6.1](https://github.com/Codeinwp/visualizer/compare/v3.6.0...v3.6.1) (2021-08-04)

- Fix broken dropdown style issue 
- Add block support in widget area
- Add wp alpha color picker support
- Fix broken chart layout issue when add long title

#### [Version 3.6.0](https://github.com/Codeinwp/visualizer/compare/v3.5.1...v3.6.0) (2021-07-08)

### Features
* Adds option to render chart as image
* Automatically render chart as image on AMP

### Fixes
* [Chart Type: TABLE] When adding a blank header, the last column of the table disappears
* Styling is not applied to Chart Area for Table Chart ( Margin, Width, Height)
* Improve compatibility with Site Kit by Google
* Loading icon doesn't disappear until you edit the chart again [Line Chart]
* Broken chart if used inside an accordion (expand/collapse)

##### [Version 3.5.1](https://github.com/Codeinwp/visualizer/compare/v3.5.0...v3.5.1) (2021-05-25)


- Fix compatibility with 3rd party plugins which use the same js library as Visualizer [#801](https://github.com/Codeinwp/visualizer/issues/801) 
- Fix fatal error when a new chart is created on PHP 8 [#795](https://github.com/Codeinwp/visualizer/issues/795) 
- Chart doesn't get refreshed automatically when the JSON endpoint is used as the data source
 
#### Features: 
- Adds option to add schema.org Dataset for license and creator [#794](https://github.com/Codeinwp/visualizer/issues/794)

#### [Version 3.5.0](https://github.com/Codeinwp/visualizer/compare/v3.4.11...v3.5.0) (2021-04-28)

#### Fixes

- Permissions tab disappears after a user modifies a chart's data 
- Conflict with Edit Flow plugin
- Improve compatibility with Ninja Forms
- Fix for color for Minor Grid Lines not working

#### Features
- Add support for key:value header to access JSON endpoints
- Option to download CSV data of the chart without the row with series type

### v3.4.11 - 2021-02-16 
 **Changes:** 
 * Development
 
 ### v3.4.10 - 2020-12-09 
 **Changes:** 
 * [Fix] Compatibility with Composer 2.0
 
 ### v3.4.9 - 2020-11-26 
 **Changes:** 
 * [Fix] Pie chart slices offset problem in the Gutenberg editor
* [Fix] Warning is thrown when remote file is used as source
* [Fix] Bubble chart legend position not working in the Gutenberg editor
 
 ### v3.4.8 - 2020-09-29 
 **Changes:** 
 * [Fix] Option to edit charts imported from JSON
 
 ### v3.4.7 - 2020-09-21 
 **Changes:** 
 * - [Fix] Import from JSON: Reordering columns only reorders the label, not the associated data
* - [Fix] numberFormat option doesn't apply in Bar charts when using annotations
* - [Fix] Google GEO chart is not rendering if 3rd data column is added
 
 ### v3.4.6 - 2020-08-11 
 **Changes:** 
 * [Feat] Show chart ID in the chart library
* [Fix] Compatibility with WP 5.5
* [Fix] Google charts: Series number format not applying in the Gutenberg editor
* [Fix] Google Table chart does not display chart if boolean values are specified
* [Fix] Duplicated enque for jsapi loader
 
 ### v3.4.5 - 2020-07-08 
 **Changes:** 
 * [Feat] New Google Table Charts
* [Feat] Option for lazy loading Google Charts
* [Feat] Option to easily copy chart shortcode code
* [Fix] Remove Inside the Chart option for the legend position for Google Pie charts
 
 ### v3.4.4 - 2020-06-16 
 **Changes:** 
 * [Feat] Option to download charts as .png images
* [Fix] Make UI more intuitive when a chart is missing in the editor
* [Fix] Clicking Copy chart shows the Copied message multiple times
* [Fix] Conflict with Modern Events Calendar plugin
* [Fix] Chart size ( width and height ) options not working for ChartJS charts
* [Fix] Resizing the window causes annotation-based charts to throw an error
* [Fix] Remove Inside the Chart option as legend position for Google Pie charts
* [Fix] Clicking Advanced Options panel breaks Bubble chart
* [Fix] Missing posts revisions on chart update
 
 ### v3.4.3 - 2020-05-04 
 **Changes:** 
 * [Feat] Improved chart creation UX
* [Feat] New option to control the number of charts per page in the Charts Library
* [Feat] New option for filtering/ordering charts in the Charts Library
* [Feat] Support for custom codes for the boolean data type in Table charts
* [Fix] Support for displaying apostrophes in charts
* [Fix] Visualizer button layout in the Classic block
* [Fix] Bulk activation of plugin aborts activation of subsequent plugins
 
 ### v3.4.2 - 2020-02-17 
 **Changes:** 
 * New Cypress tests for the Gutenberg block
 
 ### v3.4.1 - 2020-02-14 
 **Changes:** 
 * [Fix] Insert chart button in the classic block
* [Fix for Pro version] Import from chart did not work
 
 ### v3.4.0 - 2020-02-13 
 **Changes:** 
 * [Feat] Support for authentication for JSON import
* [Feat] New chart type: Bubble
* [Feat] Combine one-time import and schedule import into a single control for an online .csv file import
* [Feat] Add support for annotations and other roles
* [Feat] For every chart show the last updated date and any error that exists
* [Feat] Tested up to WP 5.3
* [Fix] When new data is imported using csv/url, the manual editor still show old data
* [Fix] Having SCRIPT_DEBUG on causes issues in real time update of charts
* [Fix] Table chart: Error appears when trying to import from JSON
* [Fix] PHP Fatal error: Uncaught Error: Cannot unset string offsets
* [Fix] Long responsive table can overflow on smaller screens
 
 ### v3.3.4 - 2019-11-15 
 **Changes:** 
 * Fix issue with table chart not loading in the block editor
 
 ### v3.3.3 - 2019-11-12 
 **Changes:** 
 * Tested upto WordPress 5.3
 
 ### v3.3.2 - 2019-10-03 
 **Changes:** 
 * Add support for Dataset schema
* Horizontal Axis formatting should apply to tooltips
 
 ### v3.3.1 - 2019-09-28 
 **Changes:** 
 * Increase minimum requirement to PHP 5.6
* Fixed issue with loading customization.js on multisites
* Fixed issue with manually editing a remotely loaded chart
* Fixed issues with cloning
* Fixed issues with ChartJS assigning default colors
* Fix security issues in block editor
 
 ### v3.3.0 - 2019-08-14 
 **Changes:** 
 * Add support for ChartJS
* Add alpha color picker for supported charts
* Fix issue with some options of DataTable
* Include DataTable charts in block editor
* Fix issue with import from JSON not working with some sources
* Add menu and onboarding page
* Fix issue with frontend action checkboxes
* Improve UX in advanced settings
 
 ### v3.2.1 - 2019-05-05 
 **Changes:** 
 * Fix issue with async loading of scripts
 
 ### v3.2.0 - 2019-05-03 
 **Changes:** 
 * Add support for charts in AMP requests
* Add support to show charts from JSON/REST endpoints
* Fix loading of Google Visualization javascript files
* Add simple editors for editing chart data
* Tested up to WP 5.2
 
 ### v3.1.3 - 2019-02-24 
 **Changes:** 
 * Fix issue with changing column settings of the last column in table chart
* Add support for query language to get subset of data from Google Spreadsheet
* Fix conflict with jquery 3.3.x
* Migrated PHPExcel to PhpSpreadsheet
* Front end action 'print' should print the chart and fall back to printing the data
* Fix issue with table chart not showing in IE
* Fix issue with multiple instances of same chart not showing
* Fix issue with date type column does not work with Combo charts
* Tested with WP 5.1
 
 ### v3.1.2 - 2018-12-06 
 **Changes:** 
 * Fix bug "Warning: A non-numeric value encountered"
* Tested with WP 5.0
 
 ### v3.1.1 - 2018-12-05 
 **Changes:** 
 * Fix issue with Gutenberg support
* Fix issue with loading new Table chart
* Fix options that don't work correctly with some charts
 
 ### v3.1.0 - 2018-12-03 
 **Changes:** 
 * Add Table chart
* Fix date format in sample files
 
 ### v3.0.12 - 2018-10-11 
 **Changes:** 
 * Added filter to enable users to change schedule of charts.
* Fixed bug with line chart with timeofday column.
* Fixed bug with scheduled charts that sometimes did not show updated data.
* Javascript can be customized on a per user basis that will not be wiped out on update.
 
 ### v3.0.11 - 2018-08-15 
 **Changes:** 
 * Fixed issue with the Series Settings options for the Table Chart
* Fixed issue with chart showing "Table has no columns" with remote sources
 
 ### v3.0.10 - 2018-07-20 
 **Changes:** 
 * Fixed problem with chart reverting to the default values
* Fixed problem with Boolean column type
* Fixed problem with the Geo chart type not saving colors options
 
 ### v3.0.9 - 2018-07-12 
 **Changes:** 
 * New chart title option for the back-end of the charts that don't allow a title on the front-end
* Store the png images of the charts in a global array that can be used in JS
* Added options for charts animations
 
 ### v3.0.8 - 2018-06-27 
 **Changes:** 
 * Added revision support for the chart post type
* Added both % and Value to the Pie Slice
* Use the blog locale for Visualizer's options
* Fixed issue with data being fetched from the remote source every single time the chart was shown
* Fixed issue with scheduled charts not being updated if one of the scheduled charts is deleted
 
 ### v3.0.7 - 2018-03-26 
 **Changes:** 
 * Adds insert button in chart library.
* Remove frontend assets where they are not needed.
* Improve non-English charts compatibility. 
* Adds a filter to change charts locale.
 
 ### v3.0.6 - 2018-02-27 
 **Changes:** 
 * Fix UTF-8 support while saving the data. 
* Improve editing experience.  
* Improves compatibility with Premium version. 
* Adds chart button into TinyMCE editor.
 
 ### v3.0.5 - 2018-01-05 
 **Changes:** 
 * Fix chart rendering bug in firefox.
* Fix review notification.
 
 ### v3.0.4 - 2017-11-27 
 **Changes:** 
 * Fix for review message notification.
 
 ### v3.0.3 - 2017-11-16 
 **Changes:** 
 * Adds compatibility with WordPress 4.9.
 
 ### v3.0.2 - 2017-10-10 
 **Changes:** 
 * Fix dependency for composer dependencies.
 
 ### v3.0.1 - 2017-10-06 
 **Changes:** 
 * Improved compatibility with various theme and plugins.
* Fix for chart type selection when creation from media popup.
 
 ### v3.0.0 - 2017-09-05 
 **Changes:** 
 * Adds support manual configuration according to Google Visualization API.
* Improves compatibility with more features from the pro version.
 
 ### v2.2.0 - 2017-08-16 
 **Changes:** 
 * Added custom number format for pie chart.
* Added frontend actions buttons ( Print, Export to CSV, Export to Excel, Copy)
 
 ### v2.1.9 - 2017-07-10 
 **Changes:** 
 * Fixed display error with hex color.
 
 ### v2.1.8 - 2017-07-03 
 **Changes:** 
 * Added chart title into library. 
* Fixed SDK issues with dashboard widget.
 
 ### v2.1.7 - 2017-06-17 
 **Changes:** 
 * Updated sdk loading logic.
 
 ### v2.1.6 - 2017-06-07 
 **Changes:** 
 - Fixed non-latin chars render.
 
 ### v2.1.5 - 2017-06-02 
 **Changes:** 
 - Fixed markup issue which caused issue on library loading.
 
 ### v2.1.4 - 2017-06-02 
 **Changes:** 
 - Added support for non Latin characters
 
 ### v2.1.3 - 2017-05-31 
 **Changes:** 
  
 ### v2.1.2 - 2017-05-30 
 **Changes:** 
 - Fixed priority issue with wp_enqueue_media
- Added latest version of sdk
 
 ### v2.1.1 - 2017-05-16 
 **Changes:** 
 - Fixed blinking chart issue.
 
 ### v2.1.0 - 2017-05-12 
 **Changes:** 
 - Fixed responsive issues on pagebuilders.
- Fixed chart rendering if container is not found.
- Added api key for geotype map.
- Added compatibility with import from post_types.
 
 ### v2.0.4 - 2017-04-21 
 **Changes:** 
 - Fixed library rendering issue. 
- Added git tag check for deployment. 
- Added wraith for visual regression testing.
 
 ### v2.0.3 - 2017-04-13 
 **Changes:** 
 - Fixed SVN deploy script. 
- Fixed release version.
 
 ### v2.0.2 - 2017-04-13 
 **Changes:** 
 - Fixed svn deploy script.
 
 ### v2.0.2 - 2017-04-13 
 **Changes:** 
 - Fixed SVN deploy
 
 ### v2.0.1 - 2017-04-13 
 **Changes:** 
 - Fixed vendor include.
 

### 2.0.0 - 13/04/2017

**Changes:** 

- Improved UI of the builder.

- Added compatibility with the new options in the pro version.

- Added new travis stack.

- Added optin for tracking.


### 1.7.6 - 20/01/2017

**Changes:** 

- Fixed issue when using the same shortcode multiple times on the same page.


### 1.7.5 - 14/12/2016

**Changes:** 

- Removed footer banner upsell

- Fixed series settings issue

- Fixed issue with comas being used in numbers


### 1.7.2 - 23/11/2016

**Changes:** 

- Improved responsive mechanism


### 1.7.1 - 20/10/2016

**Changes:** 

- Fixed bad link on grid lines


### 1.7.0 - 20/10/2016

**Changes:** 

- Release 1.7.0


### 1.6.6 - 14/09/2016

**Changes:** 

- Fixed issue on chart resizing on tabbed system


### 1.6.5 - 09/09/2016

**Changes:** 

- Fixed responsive issue

- Fixed no axis color for line and bar charts


### 1.6.0 - 19/08/2016

**Changes:** 

- Fixed potential XSS security bug

- Added support for charts in the media library

- Removed pointer for the pro version

- Added option to show legend on the left side


### 1.5.6 - 05/07/2016

**Changes:** 

- Added support for 3 more chart types

- Fixed issue with charts not saving


### 1.5.5 - 31/05/2016

**Changes:** 

- Added export feature for charts

- Fixed issue with hovering on charts


### 1.5.4 - 04/03/2016

 Changes: 


 * free search over charts

free search over charts
 * free search over charts

free search over charts
 * Merge pull request #69 from abaicus/development

!!!Changed search styles
 * Added free search text over charts
 * Merge pull request #68 from abaicus/development

Fixed Style Issues
 * Merge branch 'production' into development

# Conflicts:
#	classes/Visualizer/Plugin.php
