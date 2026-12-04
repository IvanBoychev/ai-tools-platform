// Fails fast with a clear message when the Docker stack is not running.

const CHECKS = [
  { name: 'frontend (Next.js)', url: 'http://localhost:8200/login' },
  { name: 'backend (Laravel via Nginx)', url: 'http://localhost:8201/sanctum/csrf-cookie' },
];

export default async function globalSetup(): Promise<void> {
  for (const { name, url } of CHECKS) {
    try {
      // The first request to the Next.js dev server compiles the page: allow time.
      const response = await fetch(url, { signal: AbortSignal.timeout(60_000) });
      if (response.status >= 500) {
        throw new Error(`HTTP ${response.status}`);
      }
    } catch (error) {
      const reason = error instanceof Error ? error.message : String(error);
      throw new Error(
        `Stack is not running: ${name} did not answer at ${url} (${reason}).\n` +
          'Start it from the project root with: docker compose up -d',
      );
    }
  }
}
