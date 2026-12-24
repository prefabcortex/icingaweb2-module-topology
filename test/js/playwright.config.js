const { defineConfig } = require('@playwright/test');

module.exports = defineConfig({
  testDir: '.',
  testMatch: '*.spec.js',
  reporter: 'list',
  // A test takes a second at most, a hanging layout should not keep CI waiting
  timeout: 10000,
  use: {
    browserName: 'chromium',
    headless: true,
    viewport: { width: 1200, height: 800 }
  }
});
