<?php

namespace Tests\Feature\AI;

use App\Models\MarketplaceCategory;
use App\Models\MarketplaceListing;
use App\Models\MarketplaceListingImage;
use App\Models\Availability;
use App\Models\CampusLocation;
use App\Models\CustomTopic;
use App\Models\MentorPost;
use App\Models\MentorProfile;
use App\Models\StudyMaterial;
use App\Models\Subject;
use App\Models\SubjectOffering;
use App\Models\User;
use App\Services\AI\Tools\MentorSearchTool;
use App\Services\AI\Tools\PublicMarketplaceSearchTool;
use App\Services\AI\Tools\StudyMaterialSearchTool;
use App\Services\Marketplace\MarketplaceListingService;
use App\Services\StudyMaterial\StudyMaterialService;
use Illuminate\Pagination\LengthAwarePaginator;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class AiSearchToolOutputTest extends TestCase
{
    #[Test]
    public function marketplace_browse_and_search_keep_public_fields_filters_and_limits_without_ids(): void
    {
        $service = $this->mock(MarketplaceListingService::class);
        $service->shouldReceive('getAll')
            ->once()
            ->with(['status' => 'pending'])
            ->andReturn($this->paginator($this->marketplaceListings(7), 7));
        $service->shouldReceive('getAll')
            ->once()
            ->with(['search' => 'phone', 'status' => 'pending', 'listing_type' => 'sale'])
            ->andReturn($this->paginator($this->marketplaceListings(7), 7));
        $service->shouldReceive('getAll')
            ->once()
            ->with(['search' => 'headphones', 'status' => 'pending', 'listing_type' => 'wanted'])
            ->andReturn($this->paginator($this->marketplaceListings(1, 'wanted'), 1));

        $tool = new PublicMarketplaceSearchTool($service);
        $browse = $tool->browse();
        $search = $tool->search(' phone ', 'sale');
        $neededSearch = $tool->search(' headphones ', 'wanted');

        $this->assertSame(7, $browse['total_count']);
        $this->assertSame(5, $browse['returned_count']);
        $this->assertSame(5, $search['returned_count']);
        $this->assertSame('Phone 1', $search['listings'][0]['title']);
        $this->assertSame('sale', $search['listings'][0]['listing_type']);
        $this->assertSame('Sale', $search['listings'][0]['listing_type_label']);
        $this->assertSame('Seller', $search['listings'][0]['seller_name']);
        $this->assertSame('Electronics', $search['listings'][0]['category']);
        $this->assertSame(['https://example.test/phone.jpg'], $search['listings'][0]['images']);
        $this->assertSame('wanted', $neededSearch['listings'][0]['listing_type']);
        $this->assertSame('Needed', $neededSearch['listings'][0]['listing_type_label']);
        $this->assertNoIdentifierKeys($browse);
        $this->assertNoIdentifierKeys($search);
        $this->assertNoIdentifierKeys($neededSearch);
    }

    #[Test]
    public function study_material_browse_and_search_keep_metadata_filters_and_limits_without_ids(): void
    {
        $service = $this->mock(StudyMaterialService::class);
        $service->shouldReceive('browse')
            ->once()
            ->with([], 50)
            ->andReturn($this->paginator($this->studyMaterials(12), 12));
        $service->shouldReceive('browse')
            ->once()
            ->with(['search' => 'algebra'], 50)
            ->andReturn($this->paginator($this->studyMaterials(12), 12));

        $tool = new StudyMaterialSearchTool($service);
        $browse = $tool->browse();
        $search = $tool->search(' algebra ');

        $this->assertSame(12, $browse['total_count']);
        $this->assertSame(10, $browse['returned_count']);
        $this->assertSame(10, $search['returned_count']);
        $this->assertSame('Algebra 1', $search['materials'][0]['title']);
        $this->assertSame('algebra.pdf', $search['materials'][0]['original_filename']);
        $this->assertSame('Mathematics', $search['materials'][0]['subject']);
        $this->assertSame('MATH-101', $search['materials'][0]['subject_code']);
        $this->assertSame('Uploader', $search['materials'][0]['uploader_name']);
        $this->assertNoIdentifierKeys($browse);
        $this->assertNoIdentifierKeys($search);
    }

    #[Test]
    public function mentor_search_result_format_keeps_public_post_details_without_profile_or_post_ids(): void
    {
        $mentor = new User(['name' => 'Mentor']);
        $profile = new MentorProfile;
        $profile->setAttribute('id', 17);
        $profile->setRelation('user', $mentor);

        $subject = new Subject(['subject_name' => 'Computer Science', 'subject_code' => 'CS-101']);
        $offering = new SubjectOffering;
        $offering->setAttribute('id', 23);
        $offering->setRelation('subject', $subject);

        $topic = new CustomTopic(['title' => 'Algorithms']);
        $additionalTopic = new CustomTopic(['title' => 'Data Structures']);
        $location = new CampusLocation(['name' => 'Main Campus']);
        $availability = new Availability;
        $availability->setRawAttributes([
            'id' => 31,
            'start_date' => '2027-01-10',
            'end_date' => '2027-01-12',
            'start_time' => '10:00:00',
            'end_time' => '11:00:00',
        ], true);

        $post = new MentorPost;
        $post->setRawAttributes([
            'id' => 29,
            'mentor_profile_id' => 17,
            'subject_offering_id' => 23,
            'title' => 'Algorithms Tutoring',
            'description' => 'Learn algorithm fundamentals.',
            'teaching_mode' => 'online',
            'meeting_platform' => 'Google Meet',
            'status' => 'published',
            'max_participants' => 4,
        ], true);
        $post->setRelation('mentorProfile', $profile);
        $post->setRelation('subjectOffering', $offering);
        $post->setRelation('customTopic', $topic);
        $post->setRelation('customTopics', collect([$additionalTopic]));
        $post->setRelation('campusLocation', $location);
        $post->setRelation('availabilities', collect([$availability]));

        $formatter = new \ReflectionMethod(MentorSearchTool::class, 'formatPost');
        $formatter->setAccessible(true);
        $result = $formatter->invoke(new MentorSearchTool, $post);

        $this->assertSame('Mentor', $result['mentor_name']);
        $this->assertSame('Algorithms Tutoring', $result['title']);
        $this->assertSame('Computer Science', $result['subject']);
        $this->assertSame('Algorithms', $result['custom_topic']);
        $this->assertSame(['Data Structures'], $result['additional_topics']);
        $this->assertSame('Main Campus', $result['campus_location']);
        $this->assertSame('2027-01-10', $result['availability'][0]['start_date']);
        $this->assertNoIdentifierKeys($result);
    }

    /** @return LengthAwarePaginator<int, mixed> */
    private function paginator(array $items, int $total): LengthAwarePaginator
    {
        return new LengthAwarePaginator($items, $total, 50);
    }

    /** @return array<int, MarketplaceListing> */
    private function marketplaceListings(int $count, string $type = 'sale'): array
    {
        return collect(range(1, $count))->map(function (int $number) use ($type): MarketplaceListing {
            $listing = new MarketplaceListing;
            $listing->setRawAttributes([
                'id' => 500 + $number,
                'title' => "Phone {$number}",
                'description' => 'A public phone listing.',
                'listing_type' => $type,
                'price' => 100,
                'condition' => 'good',
                'status' => 'pending',
            ], true);
            $listing->setRelation('user', new User(['name' => 'Seller']));
            $listing->setRelation('category', new MarketplaceCategory(['name' => 'Electronics']));

            $image = new MarketplaceListingImage;
            $image->setAttribute('id', 800 + $number);
            $image->setAttribute('url', 'https://example.test/phone.jpg');
            $listing->setRelation('images', collect([$image]));

            return $listing;
        })->all();
    }

    /** @return array<int, StudyMaterial> */
    private function studyMaterials(int $count): array
    {
        return collect(range(1, $count))->map(function (int $number): StudyMaterial {
            $material = new StudyMaterial;
            $material->setRawAttributes([
                'id' => 900 + $number,
                'title' => "Algebra {$number}",
                'description' => 'Algebra study notes.',
                'original_filename' => 'algebra.pdf',
                'file_type' => 'pdf',
                'file_size' => 2048,
                'status' => 'active',
                'created_at' => '2026-01-01 10:00:00',
            ], true);

            $subject = new Subject(['subject_name' => 'Mathematics', 'subject_code' => 'MATH-101']);
            $offering = new SubjectOffering;
            $offering->setRelation('subject', $subject);
            $material->setRelation('subjectOffering', $offering);
            $material->setRelation('uploader', new User(['name' => 'Uploader']));

            return $material;
        })->all();
    }

    private function assertNoIdentifierKeys(array $payload): void
    {
        foreach ($payload as $key => $value) {
            if (is_string($key)) {
                $this->assertNotSame('id', $key);
                $this->assertDoesNotMatchRegularExpression('/(?:^|_)id$/', $key);
            }

            if (is_array($value)) {
                $this->assertNoIdentifierKeys($value);
            }
        }
    }
}
