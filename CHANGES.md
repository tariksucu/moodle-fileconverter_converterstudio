# Changes

## 1.0.0 (2026-11-23)

- First release: converts documents, spreadsheets, presentations, e-books, online text and images (including
  iPhone HEIC photos) to PDF through Converter Studio, for Annotate PDF and any other use of Moodle's document
  conversion API; conversions between document formats.
- Settings for the API key, a credit limit per file and the API address; a test page that checks the key,
  converts a test document and lists recent conversions with their failure reasons.
- Background conversions, retries after passing errors, and fallback to the next converter on failure.
- Privacy API: declares the files sent to Converter Studio.
- Supports Moodle 5.2 and 5.3.
