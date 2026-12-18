# TYPO3 Extension tm_cloudfront

This extension clears the AWS CloudFront cache based on the speaking path of a page by creating an AWS CloudFront invalidation queue based on clearCacheCmd.

## Installation (TYPO3 v13)

### Using Composer

1. **Require the extension via Composer**
   In your TYPO3 project root, run:
   ```
   composer require toumoro/tm-cloudfront
   ```

## Configuration

1. **CloudFront Settings**

   - Add your configuration in the TYPO3 backend or in `config/system/settings.php`:
     ```php
     'EXTENSIONS' => [
         'tm_cloudfront' => [
             'apikey' => 'YOUR_AWS_KEY',
             'apisecret' => 'YOUR_AWS_SECRET',
             'region' => 'us-east-1',
             'version' => 'latest',
             'distributionIds' => '{"domain1.com":"DIST_ID_1", "domain2.com":"DIST_ID_2", "cdn.domain3.com":"DIST_ID_3", "domain4.com":"DIST_ID_4, DIST_ID_5", "domain5.com":""}',
             'disableLog' => false
         ]
     ]
     ```
    NB: to disable cache invalidation for a specific domain, set the distribution ID to an empty string. See domain5.com in the example above.
    NB2: set disableLog to true to disable logging of invalidation requests in the TYPO3 logs.


2. **Storage/CDN Mapping**

   - For files, set the CDN domain in the storage configuration (`domain` field).

3. **TSconfig (optional)**

   - Add to your page configuration to customize cache commands:
     ```
     distributionIds = DIST_ID_1
     ```

4. **AWS Permissions**
   - The AWS user must have permission to invalidate CloudFront cache.

5. **Logging**

   The extension logs through the TYPO3 logger, component `Toumoro.TmCloudfront`:
   - level INFO: invalidation requests and queued paths;
   - level ERROR: failed invalidations (for example an invalid or disabled AWS key), with the AWS error code.

   By default every entry goes to sys_log (`Toumoro\TmCloudfront\Log\Writer\SysLogWriter`, readable in the
   backend Log module, CLI and scheduler included). To choose other destinations per level, declare your own
   writers; this replaces the default:
     ```php
     $GLOBALS['TYPO3_CONF_VARS']['LOG']['Toumoro']['TmCloudfront']['writerConfiguration'] = [
         // no INFO entry: informational entries are dropped
         \TYPO3\CMS\Core\Log\LogLevel::ERROR => [
             \Toumoro\TmCloudfront\Log\Writer\SysLogWriter::class => [],
             \TYPO3\CMS\Core\Log\Writer\FileWriter::class => [],
         ],
     ];
     ```
   `disableLog` (deprecated) still silences every entry, errors included. Set it to 0 and configure the
   writers instead.

## Usage

- Use the "Clear Cache" button in TYPO3 to trigger CloudFront invalidation.
- Invalidations are handled automatically according to your configuration.

## Testing

```
composer install
RUNTESTS_DIR_BIN=.Build/bin/ ./Build/Scripts/runTests.sh -p 8.4 -s functional
```
