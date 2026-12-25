<?php

namespace App\Http\Requests;

use App\Enums\ProductType;
use App\Models\Product;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use Illuminate\Foundation\Http\FormRequest;
use LogicException;

class RecordProductionRequest extends FormRequest
{
    private ?Product $resolvedProduct =
        null;

    /**
     * Authorize production of one physical finished Product.
     */
    public function authorize(): bool
    {
        $this->resolvedProduct =
            Product::query()
                ->where(
                    'type',
                    ProductType::Product->value,
                )
                ->find(
                    $this->route(
                        'product',
                    ),
                );

        abort_if(
            $this->resolvedProduct ===
                null,
            404,
        );

        if (! ($this->user()?->can('manageInventory', $this->resolvedProduct) ?? false)) {
            return false;
        }

        WorkspaceFeaturePermissions::authorize($this->user(), 'production.runs.create');
        WorkspaceFeaturePermissions::authorize($this->user(), 'production.runs.post');

        return true;
    }

    /**
     * Validate a production operation driven by a saved recipe version.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'warehouse_id' => [
                'required',
                'integer',
                'min:1',
            ],

            'quantity' => [
                'required',
                'numeric',
                'gt:0',
                'regex:/^\d{1,14}(?:\.\d{1,4})?$/',
            ],

            'recipe_id' => [
                'required',
                'integer',
                'min:1',
            ],

            /*
             * Key = component ID, value = explicitly selected recipe option.
             * Components omitted here automatically use their saved default.
             */
            'selections' => [
                'sometimes',
                'array',
                'max:50',
            ],

            'selections.*' => [
                'required',
                'integer',
                'min:1',
            ],

            'note' => [
                'nullable',
                'string',
                'max:1000',
            ],
        ];
    }

    /**
     * Return the authorized finished Product.
     */
    public function product(): Product
    {
        return $this->resolvedProduct
            ?? throw new LogicException(
                'Production Product was not resolved.',
            );
    }
}
