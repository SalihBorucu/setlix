<?php

namespace App\Http\Requests\Song;

use App\Models\Song;
use App\Services\SongFileService;
use App\Services\SpotifyService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSongRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('band'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'spotify_link' => ['nullable', 'url'],
            'name' => [
                'required_if:spotify_link,null',
                'max:255',
                Rule::unique('songs')->where('band_id', $this->route('band')->id)
            ],
            'duration_seconds' => ['nullable', 'required_if:spotify_link,null', 'integer', 'min:0'],
            'notes' => ['nullable', 'string'],
            'url' => ['nullable', 'url:http,https'],
            'artist' => ['nullable', 'string', 'max:255'],
            'bpm' => ['nullable', 'integer', 'min:0'],
            'files' => ['nullable', 'array', 'max:10'], // Max 10 files
            'files.*.type' => ['required_with:files', 'string', 'in:lyrics,notes,chords,tabs,sheet_music,other'],
            'files.*.instrument' => ['required_with:files', 'string'],
            'files.*.file' => [
                'required_with:files',
                'file',
                'mimes:pdf,txt,musicxml,xml',
                'max:10240', // 10MB
            ],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'files.max' => 'You can upload a maximum of 10 files.',
            'files.*.file.max' => 'Each file must not exceed 10MB.',
            'files.*.type.in' => 'File type must be one of: lyrics, notes, chords, tabs, sheet music, or other.',
        ];
    }

    /**
     * @throws \Exception
     */
    public function importFromSpotify(): Song
    {
        $service = new SpotifyService();
        $trackDetails = $service->getTrack($this->spotify_link);

        return $this->route('band')->songs()->create($trackDetails);
    }

    /**
     * @throws \Exception
     */
    public function createSong(SongFileService $fileService): Song
    {
        $validated = $this->validated();
        $files = $validated['files'] ?? [];
        unset($validated['files']);

        $song = $this->route('band')->songs()->create($validated);

        // Handle file uploads
        if (!empty($files)) {
            foreach ($files as $fileData) {
                $fileService->store(
                    $song,
                    $fileData['file'],
                    $fileData['type'],
                    $fileData['instrument']
                );
            }
        }

        return $song;
    }
}
