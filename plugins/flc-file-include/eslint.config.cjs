// Extends the `@wordpress/scripts` default config. `@wordpress/*` packages
// are provided by WordPress at runtime (webpack externals via
// DependencyExtractionWebpackPlugin), so they are not installed as npm
// dependencies; tell the import plugin to treat them as resolvable.
const defaultConfig = require( '@wordpress/scripts/config/eslint.config.cjs' );

module.exports = [
	...defaultConfig,
	{
		settings: {
			'import/core-modules': [
				'@wordpress/api-fetch',
				'@wordpress/block-editor',
				'@wordpress/blocks',
				'@wordpress/components',
				'@wordpress/element',
				'@wordpress/i18n',
			],
		},
	},
];
