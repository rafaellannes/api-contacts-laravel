<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class ContactController extends Controller
{
    /**
     * Store multiple contacts from array with optimized performance for large datasets
     */
    public function batchStore(Request $request): JsonResponse
    {
        // Increase execution time and memory limit for large batches
        set_time_limit(600); // 10 minutes
        ini_set('memory_limit', '1G');

        // Simplified validation for better performance on large datasets
        $contactsData = $request->all();
        
        if (!is_array($contactsData) || empty($contactsData)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid data format'
            ], 422);
        }

        try {
            $totalContacts = count($contactsData);
            
            // Disable query log to save memory
            DB::disableQueryLog();
            
            // Use chunked insert for better performance
            $chunkSize = 2000; // Process 2000 records at a time
            $totalInserted = 0;
            $now = now()->format('Y-m-d H:i:s');
            
            // Process data in chunks to avoid memory issues
            $chunks = array_chunk($contactsData, $chunkSize);
            
            DB::beginTransaction();
            
            foreach ($chunks as $chunk) {
                // Prepare data for bulk insert
                $insertData = [];
                foreach ($chunk as $contactData) {
                    // Basic validation
                    if (!isset($contactData['name']) || !isset($contactData['phone']) || !isset($contactData['email'])) {
                        continue;
                    }
                    
                    $insertData[] = [
                        'name' => $contactData['name'],
                        'phone' => $contactData['phone'],
                        'email' => $contactData['email'],
                        'created_at' => $now,
                    ];
                }
                
                // Use raw DB insert for maximum performance
                if (!empty($insertData)) {
                    DB::table('contacts')->insert($insertData);
                    $totalInserted += count($insertData);
                }
                
                // Free memory after each chunk
                unset($insertData);
            }
            
            DB::commit();
            DB::enableQueryLog();

            return response()->json([
                'success' => true,
                'message' => 'Contacts created successfully',
                'count' => $totalInserted,
                'total_received' => $totalContacts
            ], 201);
            
        } catch (\Exception $e) {
            DB::rollback();
            DB::enableQueryLog();
            
            return response()->json([
                'success' => false,
                'message' => 'Error creating contacts',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get all contacts
     */
    public function index(): JsonResponse
    {
        try {
            $contacts = Contact::orderBy('id', 'desc')->get();

            return response()->json([
                'data' => $contacts->map(function ($contact) {
                    return [
                        'id' => $contact->id,
                        'name' => $contact->name,
                        'phone' => $contact->phone,
                        'email' => $contact->email,
                        'created_at' => $contact->created_at ? $contact->created_at->format('c') : null,
                    ];
                })
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error fetching contacts',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
