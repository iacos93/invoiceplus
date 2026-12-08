<?php

namespace App\Models;

/**
 * BankRuleModel — regole per i movimenti che non corrispondono a un documento
 * (commissioni, F24, stipendi, giroconti): una parola della causale e un verso
 * danno un'etichetta, e il movimento esce da quelli da abbinare. Con
 * rule_creates_expense un'uscita diventa invece una spesa pagata, con
 * l'etichetta come fornitore e la categoria della regola.
 */
class BankRuleModel extends IpBaseModel
{
    protected $table            = 'ip_bank_rules';
    protected $primaryKey       = 'rule_id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = false;

    protected $allowedFields = ['rule_pattern', 'rule_direction', 'rule_label', 'rule_creates_expense', 'expense_category_id', 'company_id'];

    protected $validationRules = [
        'rule_pattern'   => 'required|max_length[150]',
        'rule_direction' => 'required|in_list[in,out,any]',
        'rule_label'     => 'required|max_length[100]',
        'expense_category_id' => 'permit_empty|is_natural_no_zero',
    ];

    public function validationRulesLegacy(): array
    {
        return $this->validationRules;
    }

    /** @return list<array<string, mixed>> le regole dell'azienda, la più vecchia per prima */
    public function getAllOrdered(): array
    {
        return $this->scopeToCompany()->orderBy('rule_id', 'ASC')->findAll();
    }
}
