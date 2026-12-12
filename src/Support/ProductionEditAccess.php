<?php

namespace ME\MerchandisingSfl\Support;

/**
 * Edit pages of the Production screens (Fabric Requisition, Cutting, Embroidery, Sewing, Washing,
 * Finishing, Buyer QC, Packing, Final Packing List, QC / Rework): one checkbox on User Management →
 * Roles Setup → PRODUCTION → "Production Edit (all Production edit pages)" → Edit.
 * Use as @can(ProductionEditAccess::ABILITY) / $this->authorize(...); the host's Gate::before reads the role's ticks.
 */
class ProductionEditAccess
{
    public const ABILITY = 'msfl_prod_edit.edit';
}
