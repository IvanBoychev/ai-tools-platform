// Tailwind v4 runs through PostCSS in dev (--webpack) and in `next build` (Turbopack).
const config = {
  plugins: {
    "@tailwindcss/postcss": {},
  },
};

export default config;
