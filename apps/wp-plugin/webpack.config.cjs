// wp-scripts' own configuration, with one change: WordPress 6.4 and 6.5 have no `react-jsx-runtime` script, so the
// bundle brings its own few lines (admin/src/jsx-runtime.ts) instead of depending on it.
const path = require("node:path");
const config = require("@wordpress/scripts/config/webpack.config");

const isExtraction = (plugin) => plugin.constructor.name === "DependencyExtractionWebpackPlugin";
const DependencyExtractionWebpackPlugin = config.plugins.find(isExtraction).constructor;
const runtime = path.resolve(__dirname, "admin/src/jsx-runtime.ts");

module.exports = {
  ...config,
  entry: { index: path.resolve(__dirname, "admin/src/index.tsx") },
  output: { ...config.output, path: path.resolve(__dirname, "build") },
  resolve: {
    ...config.resolve,
    alias: { ...config.resolve.alias, "react/jsx-runtime": runtime },
    extensionAlias: { ".js": [".ts", ".tsx", ".js"] },
  },
  plugins: [
    ...config.plugins.filter((plugin) => !isExtraction(plugin)),
    new DependencyExtractionWebpackPlugin({
      requestToExternal: (request) => (request === "react/jsx-runtime" ? false : undefined),
    }),
  ],
};
