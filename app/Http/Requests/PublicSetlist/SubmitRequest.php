<?php

namespace App\Http\Requests\PublicSetlist;

use App\Models\Setlist;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SubmitRequest extends FormRequest
{
    private ?Setlist $setlist = null;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true; // Public access is allowed
    }

    /**
     * Get the validation rules that apply to the request.
     */
    /**
     * The shared setlist this link points at.
     */
    public function setlist(): Setlist
    {
        return $this->setlist ??= Setlist::where('public_slug', $this->route('slug'))
            ->where('is_public', true)
            ->firstOrFail();
    }

    public function rules(): array
    {
        return [
            'client_name' => 'required|string|max:255',
            'client_email' => 'required|email|max:255',
            'items' => 'required|array|max:200',
            'items.*.type' => 'required|in:song,break',
            'items.*.song_id' => ['nullable', 'required_if:items.*.type,song', Rule::exists('songs', 'id')->where('band_id', $this->setlist()->band_id)],
            'items.*.title' => 'nullable|required_if:items.*.type,break|string|max:255',
            'items.*.duration_seconds' => 'required|integer|min:0|max:86400',
            'items.*.notes' => 'nullable|string|max:2000',
            'items.*.order' => 'required|integer|min:0'
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'items.*.type.required' => 'Each item must have a type (song or break)',
            'items.*.type.in' => 'Item type must be either song or break',
            'items.*.song_id.required_if' => 'Song items must have a song ID',
            'items.*.song_id.exists' => 'Selected song does not exist',
            'items.*.title.required_if' => 'Break items must have a title',
            'items.*.duration_seconds.required' => 'Each item must have a duration',
            'items.*.order.required' => 'Each item must have an order position',
        ];
    }
} 