# AI Excerpt Writer

A small WordPress plugin that writes post excerpts with Claude.

It adds an "AI Excerpt" box to the post editor. Click Generate excerpt and it sends the saved post content to the Anthropic API and fills in the excerpt. Works in the block editor and the classic editor.

## Setup

1. Copy this folder to `wp-content/plugins/ai-excerpt-writer` and activate the plugin.
2. Go to Settings > AI Excerpt Writer and paste your Anthropic API key.
3. Open a post, save it, and click Generate excerpt.

You can change the model and target length on the settings page. The default model is `claude-haiku-5-5`.

## License

GPL-2.0-or-later
