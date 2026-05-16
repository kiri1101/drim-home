<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\FeatureValueType;
use App\Models\Feature;
use Illuminate\Database\Seeder;

class FeatureSeeder extends Seeder
{
    public function run(): void
    {
        $features = [
            ['slug' => 'max_active_listings',          'name' => 'Max active listings',          'value_type' => FeatureValueType::INT,    'description' => 'Maximum simultaneously-active listings an agent may publish.'],
            ['slug' => 'listing_analytics',            'name' => 'Listing analytics',            'value_type' => FeatureValueType::BOOL,   'description' => 'View-count and contact-rate analytics per listing.'],
            ['slug' => 'lead_management',              'name' => 'Lead management',              'value_type' => FeatureValueType::BOOL,   'description' => 'CRM tools for tracking renter leads.'],
            ['slug' => 'featured_placement',           'name' => 'Featured placement',           'value_type' => FeatureValueType::BOOL,   'description' => 'Promote listings to the top of search results.'],
            ['slug' => 'search_priority',              'name' => 'Search priority',              'value_type' => FeatureValueType::BOOL,   'description' => 'Agent\'s listings outrank free-tier listings on equal relevance.'],
            ['slug' => 'monthly_performance_report',   'name' => 'Monthly performance report',   'value_type' => FeatureValueType::BOOL,   'description' => 'Emailed monthly performance report.'],
            ['slug' => 'response_time_badge',          'name' => 'Response-time badge',          'value_type' => FeatureValueType::BOOL,   'description' => 'Public badge showing the agent\'s median response time.'],
            ['slug' => 'zone_coverage_declaration',    'name' => 'Zone coverage declaration',    'value_type' => FeatureValueType::BOOL,   'description' => 'Declare service zones surfaced in search filters.'],
            ['slug' => 'heatmaps',                     'name' => 'Heatmaps',                     'value_type' => FeatureValueType::BOOL,   'description' => 'Neighborhood condition/price heatmaps on the map.'],
            ['slug' => 'neighborhood_scores',          'name' => 'Neighborhood scores',          'value_type' => FeatureValueType::BOOL,   'description' => 'Aggregated neighborhood quality scores.'],
            ['slug' => 'exit_review_summaries',        'name' => 'Exit-review summaries',        'value_type' => FeatureValueType::BOOL,   'description' => 'Summaries of past tenants\' exit reviews for a property/area.'],
            ['slug' => 'ai_alerts',                    'name' => 'AI alerts',                    'value_type' => FeatureValueType::BOOL,   'description' => 'AI-curated alerts on saved searches and trend changes.'],
            ['slug' => 'rent_trend_analysis',          'name' => 'Rent-trend analysis',          'value_type' => FeatureValueType::BOOL,   'description' => 'Historical and forecast rent trend overlays.'],
            ['slug' => 'commute_overlays',             'name' => 'Commute overlays',             'value_type' => FeatureValueType::BOOL,   'description' => 'Commute-time overlays from a chosen anchor address.'],
            ['slug' => 'find_my_neighborhood',         'name' => 'Find-my-neighborhood',         'value_type' => FeatureValueType::BOOL,   'description' => 'Guided wizard suggesting neighborhoods from preferences.'],
            ['slug' => 'priority_alerts',              'name' => 'Priority alerts',              'value_type' => FeatureValueType::BOOL,   'description' => 'Push/email alerts before free-tier users get them.'],
        ];

        foreach ($features as $feature) {
            Feature::updateOrCreate(
                ['slug' => $feature['slug']],
                $feature,
            );
        }
    }
}
