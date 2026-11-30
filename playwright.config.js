// @ts-check
const { defineConfig, devices } = require( '@playwright/test' );

module.exports = defineConfig( {
	testDir: './specs',
	fullyParallel: false, // the specs share the plugin's settings; run them one at a time
	workers: 1,
	retries: 0,
	reporter: 'list',
	// Creates the products and settings the specs use, and puts everything back at the end
	globalSetup: require.resolve( './specs/global-setup.js' ),

	use: {
		baseURL: process.env.WP_BASE_URL,
		ignoreHTTPSErrors: true, // the Mac's local dev cert is self-signed
		screenshot: 'only-on-failure',
		// WordPress 7.2's admin animates page changes (View Transitions), which can stall painting
		// after a form submits; reduced motion turns them off.
		contextOptions: { reducedMotion: 'reduce' },
		trace: 'retain-on-failure',
	},

	projects: [
		// Logs in once and saves the session for the other specs
		{
			name: 'setup',
			testMatch: /auth\.setup\.js/,
		},
		{
			name: 'chromium',
			use: {
				...devices[ 'Desktop Chrome' ],
				storageState: 'specs/.auth/admin.json',
			},
			dependencies: [ 'setup' ],
		},
	],
} );
