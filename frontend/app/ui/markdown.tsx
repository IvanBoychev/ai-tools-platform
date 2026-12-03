import type { Components } from "react-markdown";
import ReactMarkdown from "react-markdown";

// Safe by default: raw HTML is NOT rendered (no rehype-raw), so `<script>` shows
// up as plain text, and the default urlTransform drops `javascript:` URLs.
// Images are disallowed on purpose: `![x](https://third-party/pixel.png)` would
// make every viewer's browser contact a third party (tracking, IP leak).
// Screenshots go through the upload feature instead.
const components: Components = {
  a: ({ href, children }) => {
    const external = href !== undefined && /^https?:\/\//i.test(href);
    return (
      <a
        href={href}
        {...(external ? { target: "_blank", rel: "noopener noreferrer" } : {})}
      >
        {children}
      </a>
    );
  },
};

export default function Markdown({ children }: { children: string }) {
  return (
    <div className="markdown">
      <ReactMarkdown
        components={components}
        disallowedElements={["img"]}
        unwrapDisallowed
      >
        {children}
      </ReactMarkdown>
    </div>
  );
}
