# Changelog
All notable changes to this extension will be documented in this file.

## [Unreleased]
### Added
- Logging through the TYPO3 logger (component `Toumoro.TmCloudfront`): informational entries at INFO level,
  failed invalidations at ERROR level with the AWS error code. Writers are configurable per level.
- `SysLogWriter`, the default writer: entries keep going to sys_log as before, now also without a backend user.
### Fixed
- Failed invalidations were logged as plain informational entries, and only when a backend user was available
  (nothing in CLI or scheduler contexts); they are now logged at ERROR level in every context.
- Functional test data set: `TSconfig` column name.
### Deprecated
- `disableLog`: still silences every entry, errors included. Configure the writers instead.

## [13.0.6] - 2025-10-17
### Fixed
- Fixed issue with cache invalidation when processed files are flushed.

## [13.0.5] - 2025-09-08
### Fixed
- Fixed navigation error when clearing cache while impersonating a backend user.

## [13.0.4] - 2025-09-02
### Fixed
- Fixed cache invalidation bug when creating or deleting a page.