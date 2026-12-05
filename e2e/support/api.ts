import { request, type APIRequestContext } from '@playwright/test';

import { authFile, type RoleValue } from './users';

const API_URL = 'http://localhost:8201';
// Sanctum treats a request as "stateful" (cookie session) when Origin/Referer
// is one of SANCTUM_STATEFUL_DOMAINS.
const FRONTEND_URL = 'http://localhost:8200';

/**
 * A small API client acting as a logged-in role, reusing the session cookie that
 * auth.setup.ts saved. Used only to prepare and clean up test data quickly;
 * what the tests verify still goes through the UI.
 */
export class ApiClient {
  private constructor(private readonly context: APIRequestContext) {}

  static async as(role: RoleValue): Promise<ApiClient> {
    const context = await request.newContext({
      baseURL: API_URL,
      storageState: authFile(role),
      extraHTTPHeaders: { Accept: 'application/json', Referer: `${FRONTEND_URL}/` },
    });
    return new ApiClient(context);
  }

  /** Header for write requests: refresh the XSRF-TOKEN cookie, then echo it back. */
  private async csrfHeaders(): Promise<Record<string, string>> {
    await this.context.get('/sanctum/csrf-cookie');
    const { cookies } = await this.context.storageState();
    const token = cookies.find((cookie) => cookie.name === 'XSRF-TOKEN')?.value;
    if (!token) {
      throw new Error('No XSRF-TOKEN cookie after /sanctum/csrf-cookie.');
    }
    return { 'X-XSRF-TOKEN': decodeURIComponent(token) };
  }

  async categoryId(name: string): Promise<number> {
    const response = await this.context.get('/api/categories');
    if (!response.ok()) {
      throw new Error(`GET /api/categories failed: ${response.status()}`);
    }
    const categories = (await response.json()) as { id: number; name: string }[];
    const category = categories.find((item) => item.name === name);
    if (!category) {
      throw new Error(`Category "${name}" not found. Did you run db:seed?`);
    }
    return category.id;
  }

  /** Id of the tool with exactly this name, as this role sees it (e.g. a seeded tool). */
  async findToolId(name: string): Promise<number> {
    const response = await this.context.get(`/api/tools?search=${encodeURIComponent(name)}`);
    if (!response.ok()) {
      throw new Error(`GET /api/tools failed: ${response.status()}`);
    }
    const page = (await response.json()) as { data: { id: number; name: string }[] };
    const tool = page.data.find((item) => item.name === name);
    if (!tool) {
      throw new Error(`Tool "${name}" not found. Did you run db:seed?`);
    }
    return tool.id;
  }

  /** Creates a tool with the minimum required fields. Returns its id. */
  async createTool(name: string, categoryName: string): Promise<number> {
    const categoryId = await this.categoryId(categoryName);
    const response = await this.context.post('/api/tools', {
      headers: await this.csrfHeaders(),
      multipart: {
        name,
        url: 'https://example.com',
        description: 'Created by the Playwright smoke tests.',
        usage: 'Safe to delete.',
        'category_ids[]': String(categoryId),
        'roles[]': 'frontend',
      },
    });
    if (!response.ok()) {
      throw new Error(`POST /api/tools failed: ${response.status()} ${await response.text()}`);
    }
    return ((await response.json()) as { id: number }).id;
  }

  /** Deletes a tool. 404 is fine: it is already gone. */
  async deleteTool(id: number): Promise<void> {
    const response = await this.context.delete(`/api/tools/${id}`, {
      headers: await this.csrfHeaders(),
    });
    if (!response.ok() && response.status() !== 404) {
      throw new Error(`DELETE /api/tools/${id} failed: ${response.status()}`);
    }
  }

  async dispose(): Promise<void> {
    await this.context.dispose();
  }
}
