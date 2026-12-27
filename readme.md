# WordPress Internal Linking

A powerful WordPress plugin to manage and analyze internal linking in your WordPress website.

## Description

WordPress Internal Linking is a comprehensive tool designed to help website owners and content creators optimize their internal linking structure. It provides in-depth analysis of word usage across your site, generates visual content relationship maps, and offers insights into existing internal link patterns.

## Features

- **Word Usage Analysis**: Analyze how words are used across your site's content.
- **Content Relationship Map**: Generate visual representations of content relationships based on common keywords.
- **Internal Link Analysis**: Get insights into existing internal links within your posts and pages.
- **Blacklist Management**: Easily manage a list of words to exclude from analysis.
- **Automatic Internal Linking**: Automatically add relevant internal links to your content.

## Installation

1. Download the plugin zip file.
2. Log in to your WordPress dashboard and navigate to Plugins > Add New.
3. Click on "Upload Plugin" and choose the downloaded zip file.
4. Click "Install Now" and then "Activate" to enable the plugin.

## Usage

After activation, you can find the Internal Linking menu under the Tools section in your WordPress dashboard.

### Word Usage Analysis

1. Navigate to Tools > Internal Linking > Word Usage.
2. Click on "Analyze All Content" to start the analysis.
3. View the results in a table showing words and their associated content.

### Content Relationship Map

1. Go to Tools > Internal Linking > Content Relationship Map.
2. Click "Generate Map" to create a visual representation of content relationships.
3. Use the provided buttons to delete, download as PNG, or download as SVG.

### Internal Link Analysis

1. Navigate to Tools > Internal Linking > Internal Link Analysis.
2. Click "Analyze Internal Links" to generate a diagram of existing internal links.

### Managing Blacklist

1. On the main Internal Linking page, find the "Manage Blacklist" section.
2. Use the interface to add or remove words from the blacklist.
3. Search functionality is available to easily find words in the blacklist.

The blacklist is saved in the database, so plugin updates keep it. `blacklist.php` only holds the default words. A blacklisted word is excluded as a whole word: `the` excludes "the", not "other".

### Automatic links

On single posts and pages, the first use of each analysed word in the text is linked to the most relevant other post or page. Only plain text is linked: never text inside existing links, headings, code or HTML attributes, and never a link from a post to itself. The word map is cached for 12 hours and rebuilt when content or the blacklist changes.

## Requirements

- WordPress 6.0 or higher
- PHP 7.4 or higher

<!-- OPENWPCLUB_SPONSORS_START -->
## Open-source supporters

These companies help keep Open WP Club plugins free and maintained.

<a href="https://openwpclub.com/sponsors/"><picture><source media="(prefers-color-scheme: dark)" srcset="https://openwpclub.com/sponsorship/supporters-dark.png"><img src="https://openwpclub.com/sponsorship/supporters.png" alt="Open WP Club supporters" width="960"></picture></a>

## Sponsored placements

Clearly labelled promotional campaigns, separate from our supporters.

<a href="https://openwpclub.com/advertise/"><picture><source media="(prefers-color-scheme: dark)" srcset="https://openwpclub.com/sponsorship/repos/wp-internal-linking/campaigns-dark.png"><img src="https://openwpclub.com/sponsorship/repos/wp-internal-linking/campaigns.png" alt="Open WP Club sponsored placements" width="960"></picture></a>

[Support our work](https://openwpclub.com/sponsors/) · [Discuss a campaign](https://openwpclub.com/advertise/)
<!-- OPENWPCLUB_SPONSORS_END -->

## Support

For support, feature requests, or bug reports, please open an issue on the [GitHub repository](https://github.com/Open-WP-Club/wp-internal-linking).

## Contributing

Contributions are welcome! Please feel free to submit a Pull Request.

## License

This project is licensed under the GPL-2.0 License.

## Credits

Developed by [Gabriel Kanev](https://gkanev.com)
