<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Services\AssetCompletenessService;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class AssetCompletenessQueueController extends Controller
{
    public function index(
        Request $request,
        AssetCompletenessService $completenessService
    ): View {

        $user =
            $request->user();


        $status =
            (string) $request->query(
                'status',
                'incomplete'
            );


        if (
            !in_array(
                $status,
                [
                    'all',
                    'incomplete',
                    'complete',
                ],
                true
            )
        ) {

            $status =
                'incomplete';
        }


        $search =
            trim(
                (string) $request->query(
                    'q',
                    ''
                )
            );


        $baseQuery =
            Asset::withoutGlobalScopes();


        if (
            !$user->isSuperAdmin()
        ) {

            $baseQuery->where(
                'company_id',
                $user->company_id
            );
        }


        if (
            $search !== ''
        ) {

            $baseQuery->where(
                function ($query) use ($search): void {

                    $term = '%' . $search . '%';

                    $query
                        ->whereLike('title', $term)
                        ->orWhereLike('asset_code', $term)
                        ->orWhereLike('inventory_code', $term)
                        ->orWhereLike('serial_number', $term);
                }
            );
        }


        $context =
            AssetCompletenessService::CONTEXT_ASSET_MANAGER_REVIEW;


        $allCount =
            (clone $baseQuery)
                ->count();


        $completeCount =
            $completenessService
                ->applyCompletenessFilter(
                    clone $baseQuery,
                    $context,
                    true
                )
                ->count();


        $summary = [

            'all' =>
                $allCount,

            'incomplete' =>
                $allCount - $completeCount,

            'complete' =>
                $completeCount,
        ];


        $filteredQuery =
            clone $baseQuery;


        if (
            $status === 'complete'
        ) {

            $completenessService->applyCompletenessFilter(
                $filteredQuery,
                $context,
                true
            );

        } elseif (
            $status === 'incomplete'
        ) {

            $completenessService->applyCompletenessFilter(
                $filteredQuery,
                $context,
                false
            );
        }


        $rows =
            $filteredQuery
                ->with([
                    'assetType',
                ])
                ->orderByDesc('id')
                ->paginate(20)
                ->withQueryString()
                ->through(
                    function (
                        Asset $asset
                    ) use (
                        $completenessService,
                        $context
                    ): array {

                        $result =
                            $completenessService->check(
                                $asset,
                                $context
                            );


                        return [

                            'asset' =>
                                $asset,

                            'complete' =>
                                $result['complete'],

                            'percentage' =>
                                $result['percentage'],

                            'missing' =>
                                $result['missing'],

                            'completed_count' =>
                                $result['completed_count'],

                            'total_count' =>
                                $result['total_count'],
                        ];
                    }
                );


        return view(
            'asset_completeness.index',
            compact(
                'rows',
                'summary',
                'status',
                'search'
            )
        );
    }
}
