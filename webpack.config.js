const path = require('path');
const { VueLoaderPlugin } = require('vue-loader');
const webpack = require('webpack');
const MinimizerPlugin = require('minimizer-webpack-plugin');

const isDev = process.env.NODE_ENV === 'development';

module.exports = {
  entry: {
    main: './src/main.js',
    editor: './src/editor.js',
    results: './src/results.js',
    public: './src/public.js',
    admin: './src/admin.js',
    files: './src/files.js',
  },
  output: {
    filename: 'formvox-[name].js',
    chunkFilename: 'formvox-[name].js',
    path: path.resolve(__dirname, 'js'),
    publicPath: 'auto',
    clean: true,
  },
  optimization: {
    splitChunks: false,
    // Terser, as webpack did before 5.113: its own minifier leaves our bundles about a third larger.
    minimizer: [new MinimizerPlugin({ minify: MinimizerPlugin.terserMinify, minimizerOptions: { compress: { passes: 2 } } })],
  },
  module: {
    rules: [
      {
        // An icon imported with ?raw arrives as its SVG text.
        resourceQuery: /raw/,
        type: 'asset/source',
      },
      {
        test: /\.vue$/,
        loader: 'vue-loader',
        // Template comments are notes for developers and translator hints,
        // not content: keep them out of the bundle and out of component slots.
        options: { compilerOptions: { comments: false } },
      },
      {
        test: /\.css$/,
        use: ['style-loader', 'css-loader'],
      },
      {
        test: /\.scss$/,
        use: [
          'style-loader',
          'css-loader',
          { loader: 'sass-loader', options: { api: 'modern-compiler' } },
        ],
      },
      {
        test: /\.js$/,
        loader: 'string-replace-loader',
        include: path.resolve(__dirname, 'node_modules/@nextcloud/vue'),
        options: {
          multiple: [
            {
              search: '"appName"',
              replace: '"formvox"',
              flags: 'g',
            },
            {
              search: '"appVersion"',
              replace: '"0.2.6"',
              flags: 'g',
            },
          ],
        },
      },
    ],
  },
  plugins: [
    new VueLoaderPlugin(),
    new webpack.DefinePlugin({
      __VUE_OPTIONS_API__: JSON.stringify(true),
      __VUE_PROD_DEVTOOLS__: JSON.stringify(isDev),
      __VUE_PROD_HYDRATION_MISMATCH_DETAILS__: JSON.stringify(isDev),
      appName: JSON.stringify('formvox'),
      appVersion: JSON.stringify(require('./package.json').version),
    }),
  ],
  resolve: {
    extensions: ['.js', '.vue'],
    alias: {
      '@': path.resolve(__dirname, 'src'),
      'vue': 'vue/dist/vue.runtime.esm-bundler.js',
    },
    fallback: {
      'path': false,
      'fs': false,
      'crypto': false,
      'stream': false,
      'os': false,
      'http': false,
      'https': false,
      'zlib': false,
      'string_decoder': false,
      'buffer': false,
      'util': false,
    },
  },
  mode: isDev ? 'development' : 'production',
  devtool: isDev ? 'source-map' : false,
};
