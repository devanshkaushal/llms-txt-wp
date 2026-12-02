# llms.txt and AI Crawler Policy for WordPress

A small, dependency-free WordPress plugin that makes a site easier for AI assistants to read and cite:

- **Serves `/llms.txt`** following the [llms.txt proposal](https://llmstxt.org): your site name, a one-line summary, and a linked list of your pages, posts and any custom post types, each with a short description. It rebuilds itself whenever you publish.
- **Adds an AI-crawler policy to `robots.txt`**, in one click: allow all AI crawlers, allow only AI *search* crawlers (the ones that fetch pages to answer a question and link back), or block them all.
- **Plays well with SEO plugins.** It appends to whatever robots.txt Rank Math or Yoast writes, and if another plugin already serves llms.txt, that one answers first.

Extracted from the code behind [devanshkaushal.com](https://github.com/devanshkaushal/devanshkaushal.com).

## Example output

```markdown
# Example Studio

> A two-person design studio in Pune that builds brand identities for food startups.

## Pages

- [About](https://example.com/about/): Who we are and how we work.
- [Contact](https://example.com/contact/): Start a project with us.

## Posts

- [Naming a food brand](https://example.com/naming-a-food-brand/): A five-step process we use with clients.

## Optional

- [Instagram](https://www.instagram.com/example)
```

## Install

1. Download this repository as a ZIP (**Code → Download ZIP**).
2. In WordPress: **Plugins → Add New → Upload Plugin**, choose the ZIP, then **Activate**.
3. Go to **Settings → AI search**, write a one-line summary, choose what to include and pick a crawler policy.
4. Visit `yoursite.com/llms.txt` and `yoursite.com/robots.txt` to check.

## Crawler groups

| Group | Crawlers | What they do |
|---|---|---|
| AI search | OAI-SearchBot, ChatGPT-User, PerplexityBot, Perplexity-User, Claude-SearchBot, Claude-User | Fetch pages live to answer a question, usually with a link to the source |
| AI training | GPTBot, ClaudeBot, Google-Extended, Applebot-Extended, CCBot, meta-externalagent | Collect pages to train future models |

"AI search only" is a good middle ground: you still appear in AI answers, but opt out of training. Crawler names change over time; developers can update the list with the `ltw_bots` filter.

## For developers

| Filter | Use |
|---|---|
| `ltw_bots` | Change the crawler lists: `array( 'search' => [...], 'training' => [...] )` |
| `ltw_exclude_post` | Return `true` to leave a post out: `( bool $exclude, WP_Post $post )` |
| `ltw_llms_txt` | Edit the final text before it's served |

The file is cached for a day and rebuilt on any publish, delete or settings change.

## Notes

- robots.txt and llms.txt are requests, not locks. Well-behaved crawlers follow them; others may not.
- Only real `robots.txt` handling by WordPress is affected. If your server has a physical `robots.txt` file, WordPress never sees the request: delete that file to use this plugin.

## License

GPL-2.0-or-later.

---

Made by **[Devansh Kaushal](https://devanshkaushal.com)**, search and audience strategist. Questions or ideas: open an issue.
