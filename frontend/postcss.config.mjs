// Tailwind v4 is wired through PostCSS because the dev server runs with --webpack.
// (@tailwindcss/turbopack is installed but unused; it only works under Turbopack.)
const config = {
  plugins: {
    "@tailwindcss/postcss": {},
  },
};

export default config;
