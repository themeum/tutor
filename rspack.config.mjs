import fs from 'node:fs';
import path from 'node:path';
import process from 'node:process';
import { fileURLToPath } from 'node:url';

import purgecss from '@fullhuman/postcss-purgecss';
import { RsdoctorRspackPlugin } from '@rsdoctor/rspack-plugin';
import { rspack } from '@rspack/core';
import nodeExternals from 'webpack-node-externals';

import { purgecssContent, purgecssSafelist } from './purgecss.config.mjs';
import { RestoreCommentsPlugin } from './scripts/restore-comments.mjs';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);

let version = '';

try {
  const data = fs.readFileSync('tutor.php', 'utf8');
  version = data.match(/Version:\s*([0-9]+(?:\.[0-9]+)*(?:-[0-9A-Za-z.-]+)?)/i)?.[1] || '';
} catch (err) {
  // eslint-disable-next-line no-console
  console.log(`Error reading version from tutor.php: ${err}`);
}

const createSwcLoaderOptions = (isDevelopment) => ({
  jsc: {
    parser: {
      syntax: 'typescript',
      tsx: true,
      decorators: false,
    },
    externalHelpers: true,
    transform: {
      react: {
        runtime: 'automatic',
        development: isDevelopment,
        refresh: false,
        importSource: '@emotion/react',
      },
      reactCompiler: {
        target: '18',
      },
    },
    experimental: {
      plugins: [
        [
          '@swc/plugin-emotion',
          {
            sourceMap: isDevelopment,
            autoLabel: 'dev-only',
            labelFormat: '[local]',
            cssPropOptimization: true,
          },
        ],
      ],
    },
  },
  env: {
    targets: 'Chrome >= 58, Firefox >= 54, Safari >= 10.1, Edge >= 16',
  },
});

const createConfig = (env, options) => {
  const mode = options.mode || 'development';
  // Emotion reads NODE_ENV to decide on debug labels, and a shell-level value would otherwise win over --mode.
  process.env.NODE_ENV = mode;
  const isDevelopment = mode === 'development';
  const isMakePot = env?.['make-pot'];

  const cssLoaderConfig = {
    loader: 'css-loader',
    options: {
      url: {
        filter: (url) => {
          return /\.(woff2?|woff|ttf|otf|eot)(\?.*)?$/i.test(url);
        },
      },
    },
  };

  const sassLoaderConfig = {
    loader: 'sass-loader',
    options: {
      implementation: 'sass',
      sassOptions: {
        outputStyle: isDevelopment ? 'expanded' : 'compressed',
      },
    },
  };

  const baseConfig = {
    mode,
    cache: false,
    module: {
      rules: [
        {
          test: /\.s[ac]ss$/i,
          include: [path.resolve(__dirname, 'assets/core/scss')],
          use: [
            rspack.CssExtractRspackPlugin.loader,
            cssLoaderConfig,
            {
              loader: 'postcss-loader',
              options: {
                postcssOptions: {
                  plugins: [
                    !isDevelopment &&
                      purgecss({
                        content: purgecssContent,
                        defaultExtractor: (content) => content.match(/[\w-/:]+(?<!:)/g) || [],
                        safelist: purgecssSafelist,
                      }),
                  ].filter(Boolean),
                },
              },
            },
            sassLoaderConfig,
          ],
        },
        {
          test: /\.s[ac]ss$/i,
          exclude: [path.resolve(__dirname, 'assets/core/scss')],
          use: [rspack.CssExtractRspackPlugin.loader, cssLoaderConfig, sassLoaderConfig],
        },
        {
          test: /\.css$/i,
          exclude: /\.s[ac]ss$/i,
          use: ['style-loader', 'css-loader'],
        },
        {
          test: /\.(js|ts|jsx|tsx)$/,
          exclude: [/node_modules/, /\.cy\.(ts|tsx)$/],
          use: [
            {
              loader: 'builtin:swc-loader',
              options: createSwcLoaderOptions(isDevelopment),
            },
          ],
        },
        {
          test: /\.(png|jp(e*)g|gif|webp)$/,
          type: 'asset/resource',
          generator: {
            // Tutor Pro links to these files, so a changed image must not change its name.
            filename: 'js/images/[name][ext]?[hash:8]',
          },
        },
        {
          test: /\.(woff2?|woff|ttf|otf|eot)$/,
          type: 'asset/resource',
          generator: {
            filename: 'fonts/[name][ext]',
          },
        },
        {
          test: /\.svg$/i,
          issuer: /\.[jt]sx?$/,
          use: ['@svgr/webpack'],
        },
      ],
    },
    plugins: [
      new rspack.CssExtractRspackPlugin({
        filename: (pathData) => {
          const entryName = pathData.chunk.name;
          if (entryName === 'tutor-cart-button-scss') {
            return 'blocks/cart-button/index.css';
          }
          return `css/${entryName.replace('-scss', '')}.min.css`;
        },
        chunkFilename: (pathData) => {
          const entryName = pathData.chunk.name.replace('-scss', '');
          return `css/lazy-chunks/${entryName}.min.css`;
        },
      }),
      new rspack.CopyRspackPlugin({
        patterns: [
          {
            from: 'assets/src/blocks/cart-button/block.json',
            to: 'blocks/cart-button/block.json',
          },
          {
            from: 'assets/src/blocks/cart-button/render.php',
            to: 'blocks/cart-button/render.php',
          },
          {
            from: 'assets/src/blocks/student-registration/block.json',
            to: 'blocks/student-registration/block.json',
          },
          {
            from: 'assets/src/blocks/instructor-registration/block.json',
            to: 'blocks/instructor-registration/block.json',
          },
        ],
      }),
      new rspack.ProvidePlugin({
        React: 'react',
      }),
      new rspack.DefinePlugin({
        'process.env.MAKE_POT': JSON.stringify(!!isMakePot),
        'process.env.NODE_ENV': JSON.stringify(mode),
        __TUTOR_TEXT_DOMAIN__: JSON.stringify(process.env.TEXT_DOMAIN || 'tutor'),
      }),
      (!isDevelopment || isMakePot) && new RestoreCommentsPlugin(),
      process.env.RSDOCTOR && new RsdoctorRspackPlugin({}),
    ].filter(Boolean),
    externals: {
      react: 'React',
      'react-dom': 'ReactDOM',
      '@wordpress/i18n': 'wp.i18n',
      '@wordpress/blocks': 'wp.blocks',
      '@wordpress/block-editor': 'wp.blockEditor',
      '@wordpress/components': 'wp.components',
    },
    devtool: isDevelopment ? 'source-map' : false,
    stats: {
      preset: 'errors-warnings',
      colors: true,
      errorDetails: true,
      modules: false,
      chunks: false,
      chunkModules: false,
      reasons: false,
      children: false,
      entrypoints: true,
      assets: isDevelopment,
    },
    ignoreWarnings: [/CROSS-CHUNKS-PACKAGE/, /asset size limit/, /entrypoint size limit/],
    performance: {
      hints: false,
    },
    optimization: {
      splitChunks: {
        cacheGroups: {
          default: false,
          defaultVendors: false,
          // Must stay registered as a dependency of both scripts in classes/Assets.php.
          settings: {
            name: 'tutor-settings-shared',
            chunks: (chunk) => chunk.name in settingsEntries,
            minChunks: 2,
            enforce: true,
          },
          // Vendor code only: strings in an unnamed lazy chunk would not get translations.
          courseBuilderVendors: !isDevelopment && {
            test: /[\\/]node_modules[\\/]/,
            chunks: (chunk) => chunk.name?.startsWith('tutor-course-builder-'),
            minChunks: 2,
            enforce: true,
          },
        },
      },
    },
    output: {
      path: path.resolve('./assets'),
      filename: createOutputFileName,
      chunkFilename: createChunkFilename,
    },
    resolve: {
      extensions: ['.js', '.jsx', '.ts', '.tsx', '.scss', '.css'],
      fallback: {
        fs: false,
        path: false,
        os: false,
        url: false,
      },
      alias: resolveAliases,
    },
  };

  if ('production' === mode) {
    baseConfig.optimization = {
      ...baseConfig.optimization,
      minimize: true,
      minimizer: [
        new rspack.SwcJsMinimizerRspackPlugin({
          extractComments: true,
          minimizerOptions: {
            compress: {
              conditionals: false,
            },
            ecma: 2015,
            mangle: {
              reserved: ['__', '_x', '_n', '_nx'],
            },
            format: {
              // Translator comments are re-added after minification by RestoreCommentsPlugin.
              comments: false,
            },
          },
        }),
        new rspack.LightningCssMinimizerRspackPlugin({
          minimizerOptions: {
            exclude: {
              logicalProperties: true,
            },
          },
        }),
      ],
    };
    baseConfig.output.clean = {
      keep: (assetPath) => {
        const keepDirectories = [
          'assets/fonts/',
          'assets/icons/',
          'assets/images/',
          'assets/lib/',
          'assets/src/',
          'assets/json/',
          'assets/core/',
        ];
        return keepDirectories.some((dir) => assetPath.includes(dir));
      },
    };
  }

  if (isMakePot) {
    baseConfig.externals = [nodeExternals()];
    baseConfig.optimization = {
      minimize: false,
    };
  }

  return baseConfig;
};

// Always loaded on the same page, so they share a chunk.
const settingsEntries = {
  'tutor-tax-settings': './assets/src/js/v3/entries/tax-settings/index.tsx',
  'tutor-payment-settings': './assets/src/js/v3/entries/payment-settings/index.tsx',
};

const jsEntries = {
  tutor: './assets/src/js/v2/common.js',
  'tutor-core': './assets/core/ts/index.ts',
  'tutor-front': './assets/src/js/front/tutor-front.js',
  'tutor-admin': './assets/src/js/admin-dashboard/tutor-admin.js',
  'tutor-setup': './assets/src/js/admin-dashboard/tutor-setup.js',
  'tutor-gutenberg': './assets/src/js/gutenberg/index.js',
  'tutor-gutenberg-cart-button': {
    import: './assets/src/blocks/cart-button/index.js',
    filename: 'blocks/cart-button/index.js',
  },
  'tutor-course-builder': './assets/src/js/v3/entries/course-builder/index.tsx',
  'tutor-order-details': './assets/src/js/v3/entries/order-details/index.tsx',
  'tutor-coupon': './assets/src/js/v3/entries/coupon-details/index.tsx',
  ...settingsEntries,
  'tutor-addon-list': './assets/src/js/v3/entries/addon-list/index.tsx',
  'tutor-import-export': './assets/src/js/v3/entries/import-export/index.tsx',
  'tutor-dashboard': './assets/src/js/frontend/dashboard/index.ts',
  'tutor-learning-area': './assets/src/js/frontend/learning-area/index.ts',
};

const scssEntries = {
  'tutor-front-scss': './assets/src/scss/front/index.scss',
  'tutor-cart-button-scss': './assets/src/blocks/cart-button/style.scss',
  'tutor-admin-scss': './assets/src/scss/admin-dashboard/index.scss',
  'tutor-setup-scss': './assets/src/scss/admin-dashboard/tutor-setup.scss',
  'tutor-scss': './v2-library/src/scss/main.scss',
  'tutor-icon-scss': './v2-library/tutor-icon/tutor-icon.scss',
  'tutor-core-scss': './assets/core/scss/main.scss',
  'tutor-kids-scss': './assets/src/scss/frontend/kids/index.scss',
  'tutor-dashboard-scss': './assets/src/scss/frontend/main/dashboard.scss',
  'tutor-learning-area-scss': './assets/src/scss/frontend/main/learning-area.scss',
};

const resolveAliases = {
  '@Core': path.resolve(__dirname, './assets/core'),
  '@Icons': path.resolve(__dirname, './assets/icons'),
  '@TutorShared': path.resolve(__dirname, './assets/src/js/v3/shared'),
  '@SharedImages': path.resolve(__dirname, './assets/src/js/v3/public/images'),
  '@CourseBuilderComponents': path.resolve(__dirname, './assets/src/js/v3/entries/course-builder/components/'),
  '@CourseBuilderServices': path.resolve(__dirname, './assets/src/js/v3/entries/course-builder/services/'),
  '@CourseBuilderConfig': path.resolve(__dirname, './assets/src/js/v3/entries/course-builder/config/'),
  '@CourseBuilderPages': path.resolve(__dirname, './assets/src/js/v3/entries/course-builder/pages/'),
  '@CourseBuilderUtils': path.resolve(__dirname, './assets/src/js/v3/entries/course-builder/utils/'),
  '@CourseBuilderContexts': path.resolve(__dirname, './assets/src/js/v3/entries/course-builder/contexts/'),
  '@OrderDetails': path.resolve(__dirname, './assets/src/js/v3/entries/order-details/'),
  '@CouponDetails': path.resolve(__dirname, './assets/src/js/v3/entries/coupon-details/'),
  '@AddonList': path.resolve(__dirname, './assets/src/js/v3/entries/addon-list/'),
  '@ImportExport': path.resolve(__dirname, './assets/src/js/v3/entries/import-export/'),
  '@FrontendComponents': path.resolve(__dirname, './assets/src/js/frontend/components'),
  '@FrontendTypes': path.resolve(__dirname, './assets/src/js/frontend/types'),
  '@FrontendServices': path.resolve(__dirname, './assets/src/js/frontend/services'),
  '@FrontendDashboard': path.resolve(__dirname, './assets/src/js/frontend/dashboard'),
  '@LearningArea': path.resolve(__dirname, './assets/src/js/frontend/learning-area'),
};

const isScssEntry = (entry) => {
  return String(entry).includes('-scss');
};

const createOutputFileName = (pathData) => {
  const entryName = pathData.chunk.name;
  if (isScssEntry(entryName)) {
    return 'css/ignore/[name].css.ignore';
  }
  return `js/[name].js`;
};

const createChunkFilename = (entryPath) => {
  if (isScssEntry(entryPath)) {
    return `css/ignore/[name].css.ignore?ver=${version}`;
  }
  return `js/lazy-chunks/[name].js?ver=${version}`;
};

export default (env, options) => {
  const baseConfig = createConfig(env, options);
  const isDevelopment = options.mode === 'development';
  const isMakePot = env?.['make-pot'];

  const allEntries = { ...jsEntries, ...scssEntries };

  if (isDevelopment) {
    // The settings entries share a chunk, so they must be compiled together.
    const separateEntries = Object.entries(allEntries)
      .filter(([name]) => !(name in settingsEntries))
      .map(([name, entryPath]) => ({ [name]: entryPath }));

    return [settingsEntries, ...separateEntries].map((entry) => ({
      ...baseConfig,
      name: Object.keys(entry).join('+'),
      entry,
    }));
  }

  return {
    ...baseConfig,
    entry: isMakePot ? jsEntries : allEntries,
  };
};
