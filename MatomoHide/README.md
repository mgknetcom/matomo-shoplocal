# MatomoHide

A standalone Matomo On-Premise plugin for the reporting menu and widget picker. It hides the ProfessionalServices preview pages for funnels, session recordings, heatmaps, A/B tests, crash analytics, custom reports, forms and media analytics. It also hides the Marketplace paid-plugins widget. Marketplace browsing, installed reporting plugins and individual dismissal preferences remain available. Contextual banners inside reports are outside the scope of this plugin.

Extract the ZIP into Matomo's `plugins/` directory and run `php console plugin:activate MatomoHide` as the web server user. To restore Matomo's usual menu for each user, run `php console plugin:deactivate MatomoHide`.
