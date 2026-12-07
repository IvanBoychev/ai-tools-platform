import { request, type APIRequestContext } from '@playwright/test';

import { authFile, PASSWORD, type RoleValue } from './users';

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

  /**
   * Edits a tool as this role (`POST` with `_method=PUT`, like the frontend). The tool must be one
   * this role may edit. A real change by a non-owner sends an approved or rejected tool back to
   * `pending`; for a pending tool it changes `updated_at` (the version the owner reviews).
   */
  async updateTool(id: number, name: string, categoryName: string, description: string): Promise<void> {
    const categoryId = await this.categoryId(categoryName);
    const response = await this.context.post(`/api/tools/${id}`, {
      headers: await this.csrfHeaders(),
      multipart: {
        _method: 'PUT',
        name,
        url: 'https://example.com',
        description,
        usage: 'Safe to delete.',
        'category_ids[]': String(categoryId),
        'roles[]': 'frontend',
      },
    });
    if (!response.ok()) {
      throw new Error(`PUT /api/tools/${id} failed: ${response.status()} ${await response.text()}`);
    }
  }

  /** The HTTP status of `GET /api/tools/{id}` for this role: 200 = visible, 404 = hidden (or gone). */
  async toolHttpStatus(id: number): Promise<number> {
    const response = await this.context.get(`/api/tools/${id}`);
    return response.status();
  }

  /** Approves a pending tool as the owner, with the `updated_at` the owner "saw" (the 409 rule). */
  async approveTool(id: number): Promise<void> {
    const tool = await this.context.get(`/api/tools/${id}`);
    if (!tool.ok()) {
      throw new Error(`GET /api/tools/${id} failed: ${tool.status()}`);
    }
    const { updated_at } = (await tool.json()) as { updated_at: string };
    const response = await this.context.post(`/api/admin/tools/${id}/approve`, {
      headers: await this.csrfHeaders(),
      data: { updated_at },
    });
    if (!response.ok()) {
      throw new Error(`Approve of tool ${id} failed: ${response.status()} ${await response.text()}`);
    }
  }

  /** Sets this role's rating of a tool (1..5). The tool must be approved and not this role's own. */
  async rateTool(id: number, rating: number): Promise<void> {
    const response = await this.context.put(`/api/tools/${id}/rating`, {
      headers: await this.csrfHeaders(),
      data: { rating },
    });
    if (!response.ok()) {
      throw new Error(`PUT /api/tools/${id}/rating failed: ${response.status()} ${await response.text()}`);
    }
  }

  /**
   * Posts a comment as this role. Returns its id. The tool must be approved. Creating a comment is
   * limited to 10 a minute per user: a 429 is waited out once (its Retry-After), so a run that comes
   * right after another one does not fail for a limit that is not the thing under test.
   */
  async addComment(toolId: number, body: string): Promise<number> {
    let response = await this.context.post(`/api/tools/${toolId}/comments`, {
      headers: await this.csrfHeaders(),
      data: { body },
    });
    if (response.status() === 429) {
      const wait = Number.parseInt(response.headers()['retry-after'] ?? '60', 10);
      await new Promise((resolve) => setTimeout(resolve, (Number.isNaN(wait) ? 60 : wait) * 1000 + 500));
      response = await this.context.post(`/api/tools/${toolId}/comments`, {
        headers: await this.csrfHeaders(),
        data: { body },
      });
    }
    if (response.status() !== 201) {
      throw new Error(`POST /api/tools/${toolId}/comments failed: ${response.status()} ${await response.text()}`);
    }
    return ((await response.json()) as { id: number }).id;
  }

  /** Changes the text of this role's own comment (it becomes „(редактиран)“). */
  async editComment(commentId: number, body: string): Promise<void> {
    const response = await this.context.patch(`/api/comments/${commentId}`, {
      headers: await this.csrfHeaders(),
      data: { body },
    });
    if (!response.ok()) {
      throw new Error(`PATCH /api/comments/${commentId} failed: ${response.status()} ${await response.text()}`);
    }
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

  /**
   * Fortify's password confirmation (valid 15 minutes for this session). The owner's sensitive
   * admin calls (policy, 2FA reset) answer 423 without it.
   */
  async confirmPassword(): Promise<void> {
    const response = await this.context.post('/user/confirm-password', {
      headers: await this.csrfHeaders(),
      data: { password: PASSWORD },
    });
    if (response.status() !== 201) {
      throw new Error(`POST /user/confirm-password failed: ${response.status()}`);
    }
  }

  /** The current 2FA policy: `owner` (only the owner must have 2FA) or `all`. Owner only. */
  async twoFactorPolicy(): Promise<'owner' | 'all'> {
    const response = await this.context.get('/api/admin/settings');
    if (!response.ok()) {
      throw new Error(`GET /api/admin/settings failed: ${response.status()}`);
    }
    const body = (await response.json()) as { two_factor_policy: { value: 'owner' | 'all' } };
    return body.two_factor_policy.value;
  }

  /** Sets the 2FA policy (after a password confirmation). Owner only. */
  async setTwoFactorPolicy(policy: 'owner' | 'all'): Promise<void> {
    await this.confirmPassword();
    const response = await this.context.put('/api/admin/settings', {
      headers: await this.csrfHeaders(),
      data: { two_factor_policy: policy },
    });
    if (!response.ok()) {
      throw new Error(`PUT /api/admin/settings failed: ${response.status()} ${await response.text()}`);
    }
  }

  /**
   * Clears the 2FA of a user (lost-phone reset). 422 means "that user has none": already clean.
   * Owner only; it also ends all sessions of that user.
   */
  async resetTwoFactor(email: string): Promise<void> {
    const list = await this.context.get('/api/users');
    if (!list.ok()) {
      throw new Error(`GET /api/users failed: ${list.status()}`);
    }
    const users = (await list.json()) as { id: number; email: string }[];
    const user = users.find((item) => item.email === email);
    if (!user) {
      throw new Error(`User "${email}" not found. Did you run db:seed?`);
    }

    await this.confirmPassword();
    const response = await this.context.post(`/api/admin/users/${user.id}/two-factor/reset`, {
      headers: await this.csrfHeaders(),
    });
    if (!response.ok() && response.status() !== 422) {
      throw new Error(`2FA reset of ${email} failed: ${response.status()} ${await response.text()}`);
    }
  }

  async dispose(): Promise<void> {
    await this.context.dispose();
  }
}
