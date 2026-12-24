const { defineConfig } = require('@playwright/test');

module.exports = defineConfig({
  // Those of an extension instead, see frontend.sh
  testDir: process.env.EXTENSION ? process.env.EXTENSION + '/test/js' : '.',
  testMatch: '*.spec.js',
  outputDir: process.env.EXTENSION ? '/tmp/test-results' : 'test-results',
  reporter: 'list',
  // A test takes a second at most, a hanging layout should not keep CI waiting
  timeout: 10000,
  use: {
    browserName: 'chromium',
    headless: true,
    viewport: { width: 1200, height: 800 }
  }
});
