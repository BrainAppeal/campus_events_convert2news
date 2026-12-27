# CHANGELOG.md

## 6.1.0 (2026-12-27)

### Fixed:
- update the existing news instead of creating two new records for each event on every conversion
- remove the news of deleted events in the same import run
- clear the cached pages with converted news after each conversion

### Added:
- upgrade wizard "Remove duplicate news of converted events"; run it before the next import, so that the existing news are
  assigned to their events again

### Changed:
- raise the dependency of `campus_events_connector` to version 6.1

## 6.0.0 (2026-06-01)

### Added:
- compatibility with TYPO3 14.3 LTS

## 5.1.0 (2026-01-04)
- remove old API support

## 5.0.0 (2024-12-09)

### Added:
- compatibility with TYPO3 13.4 LTS

## 4.0.3 (2024-06-11)

### Fixed:
- prevent exceptions for invalid file references

## 4.0.2 (2024-06-05)

### Fixed:
- manual execution of import causes LinkButton exception in TYPO3 11.5

## 4.0.1 (2024-05-27)

### Fixed:
- remove TCA migration messages for TYPO3 12.4
- fix news icon in convert configuration 

## 4.0.0 (2023-04-27)

### Added
- compatibility with TYPO3 12 LTS (12.4.0)

## 3.0.3 (2023-04-13)

### Added
- Compatiblity with EXT:news >= 11.0

### Changed:
- code cleanup

### Fixed:
- respect default site language for translating labels in bodytext template
