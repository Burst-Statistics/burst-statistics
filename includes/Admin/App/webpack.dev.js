const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );
const { TanStackRouterWebpack } = require( '@tanstack/router-plugin/webpack' );
const path = require( 'path' );
const webpack = require( 'webpack' );
const ESLintPlugin = require( 'eslint-webpack-plugin' );

module.exports = {
  ...defaultConfig,
  target: 'web',
  entry: {
    index: path.resolve( __dirname, 'src/index.tsx' ),
    editor: path.resolve( __dirname, 'src/editor.tsx' ),
    'campaign-posts': path.resolve( __dirname, 'src/campaign-posts.tsx' ),
    network: path.resolve( __dirname, 'src/network/index.tsx' )
  },
  externals: {
    ...( defaultConfig.externals || {}),
    react: 'React',
    'react-dom': 'ReactDOM'
  },
  mode: 'development',
  devtool: 'eval-source-map', // Faster source maps for development
  output: {
    ...defaultConfig.output,
    filename: '[name].js',
    chunkFilename: '[name].js',
    clean: { keep: /^(fonts|images)\/|^tailwind\.generated\.css(\.map)?$/ }, // keep wp-scripts' fonts/images rule, plus the postcss output that lives next to the JS bundle
  },
  resolve: {
    ...defaultConfig.resolve,
    extensions: [ '.ts', '.tsx', '.js', '.jsx' ], // Add .ts and .tsx extensions
    alias: {
      '@': path.resolve( __dirname, 'src' ), // Alias for src directory
      'styled-components': path.resolve( __dirname, 'node_modules/styled-components' ) //fix style components error in console.
    }
  },
  module: {
    ...defaultConfig.module,
    rules: [
      ...defaultConfig.module.rules,

      // Add TypeScript loader
      {
        test: /\.[jt]sx?$/,
        exclude: /node_modules/,
        use: [
          {
            loader: 'ts-loader',
            options: {
              configFile: path.resolve( __dirname, 'tsconfig.json' )
            }
          }
        ]
      }
    ]
  },
  plugins: [
    ...defaultConfig.plugins,
    TanStackRouterWebpack({ target: 'react', autoCodeSplitting: true }), // Add TanStackRouterWebpack plugin
    new ESLintPlugin({
      extensions: [ 'js', 'jsx', 'ts', 'tsx' ],
      emitWarning: true, // Show warnings in the output
      failOnError: false, // Optionally fail the build when an error is found
      overrideConfig: {
        rules: {
          'react/prop-types': 'off',
          'no-unused-vars': 'off'
        }
      }
    })
  ],
  watchOptions: {
    ignored: /node_modules/,
    poll: 1000,           // check for changes every second
    aggregateTimeout: 200
  },
  devServer: {
    hot: true,
    liveReload: true,
    static: {
      directory: path.resolve( __dirname, 'dist' ),
      watch: true
    },
    watchFiles: {
      paths: [ 'src/**/*' ],
      options: { usePolling: true, interval: 1000 }
    },
    client: { overlay: true }
  }
};
