<?php

class Clientes_model extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
    }

    public function get($table, $fields, $where = '', $perpage = 0, $start = 0, $one = false, $array = 'array')
    {
        $this->db->select($fields);
        $this->db->from($table);
        if ($table === 'clientes') {
            $this->db->where('empresa_id', empresa_ativa_id());
        }
        $this->db->order_by('idClientes', 'desc');
        $this->db->limit($perpage, $start);
        if ($where) {
            $this->db->group_start();
            $this->db->like('nomeCliente', $where);
            $this->db->or_like('documento', $where);
            $this->db->or_like('email', $where);
            $this->db->or_like('telefone', $where);
            $this->db->group_end();
        }

        $query = $this->db->get();

        $result = ! $one ? $query->result() : $query->row();

        return $result;
    }

    /**
     * Clientes da listagem (#2852), do mais recente para o mais antigo.
     *
     * @param  array{pesquisa?: string, tipo?: 'cliente'|'fornecedor'}  $filtros  Saída de listagemFiltros()
     */
    public function listar(array $filtros, int $limite, int $offset): array
    {
        $this->aplicarFiltros($filtros);

        return $this->db
            ->order_by('idClientes', 'desc')
            ->limit($limite, max(0, $offset))
            ->get('clientes')
            ->result();
    }

    /**
     * Total da listagem com os mesmos filtros de listar(): a paginação conta
     * só o que a busca encontra.
     */
    public function contar(array $filtros): int
    {
        $this->aplicarFiltros($filtros);

        return (int) $this->db->count_all_results('clientes');
    }

    /**
     * pesquisa procura em nome, documento, e-mail, telefone e celular (o OR
     * fica entre parênteses, para não anular o filtro de tipo); tipo separa
     * clientes de fornecedores.
     */
    private function aplicarFiltros(array $filtros): void
    {
        $this->db->where('clientes.empresa_id', empresa_ativa_id());

        if (($filtros['pesquisa'] ?? '') !== '') {
            $pesquisa = trim((string) $filtros['pesquisa']);
            $this->db->group_start();
            dbAplicarLikeCampos($this->db, ['nomeCliente', 'documento', 'email', 'telefone', 'celular'], $pesquisa);
            if (ctype_digit($pesquisa)) {
                $this->db->or_where('codigo', (int) $pesquisa);
                $this->db->or_where('idClientes', (int) $pesquisa);
            }
            $this->db->group_end();
        }

        if (($filtros['tipo'] ?? '') !== '') {
            $this->db->where('fornecedor', $filtros['tipo'] === 'fornecedor' ? 1 : 0);
        }

        if (($filtros['status'] ?? '') !== '') {
            $this->db->where('ativo', $filtros['status'] === 'inativo' ? 0 : 1);
        }
    }

    public function getById($id)
    {
        $this->db->where('idClientes', $id);
        $this->db->where('empresa_id', empresa_ativa_id());
        $this->db->limit(1);

        return $this->db->get('clientes')->row();
    }

    /**
     * Gera o próximo ID sequencial de cliente (1, 2, 3...) para evitar saltos de auto-increment do TiDB.
     */
    public function gerarProximoCodigo(int $empresaId): int
    {
        $ultimo = $this->db->select_max('codigo')
            ->where('empresa_id', $empresaId)
            ->get('clientes')
            ->row();

        return ($ultimo && (int) $ultimo->codigo > 0) ? ((int) $ultimo->codigo + 1) : 1;
    }

    public function gerarProximoId(): int
    {
        $ultimo = $this->db->select_max('idClientes')->get('clientes')->row();

        return ($ultimo && (int) $ultimo->idClientes > 0) ? ((int) $ultimo->idClientes + 1) : 1;
    }

    public function add($table, $data)
    {
        if ($table === 'clientes') {
            $empresaId = (int) ($data['empresa_id'] ?? empresa_ativa_id());
            $data['empresa_id'] = $empresaId;
            if (empty($data['codigo'])) {
                $data['codigo'] = $this->gerarProximoCodigo($empresaId);
            }
            if (empty($data['idClientes'])) {
                $data['idClientes'] = $this->gerarProximoId();
            }
        }

        $this->db->insert($table, $data);
        if ($this->db->affected_rows() == '1') {
            return $data['idClientes'] ?? $this->db->insert_id($table);
        }

        return false;
    }

    public function edit($table, $data, $fieldID, $ID)
    {
        $this->db->where($fieldID, $ID);
        if ($table === 'clientes') {
            $this->db->where('empresa_id', empresa_ativa_id());
        }
        $this->db->update($table, $data);

        if ($this->db->affected_rows() >= 0) {
            // Senha trocada: os access tokens da API do cliente deixam de valer.
            if ($table === 'clientes' && $fieldID === 'idClientes' && isset($data['senha'])) {
                $this->load->library('Authorization_Token');
                $this->authorization_token->incrementarVersao('clientes', 'idClientes', (int) $ID);
            }

            return true;
        }

        return false;
    }

    public function delete($table, $fieldID, $ID)
    {
        $this->db->where($fieldID, $ID);
        if ($table === 'clientes') {
            $this->db->where('empresa_id', empresa_ativa_id());
        }
        $this->db->delete($table);
        if ($this->db->affected_rows() == '1') {
            return true;
        }

        return false;
    }

    public function count($table)
    {
        if ($table === 'clientes') {
            return $this->db->where('empresa_id', empresa_ativa_id())->count_all_results('clientes');
        }

        return $this->db->count_all($table);
    }

    /** OS do cliente, das mais recentes para as mais antigas. */
    public function osDoCliente(int $id, int $limite, int $offset = 0): array
    {
        $qb = $this->db->where('clientes_id', $id);
        if ($this->db->field_exists('empresa_id', 'os')) {
            $qb->where('empresa_id', empresa_ativa_id());
        }

        return $qb->order_by('idOs', 'desc')->limit($limite, $offset)->get('os')->result();
    }

    /** Vendas do cliente, das mais recentes para as mais antigas. */
    public function vendasDoCliente(int $id, int $limite, int $offset = 0): array
    {
        $qb = $this->db->where('clientes_id', $id);
        if ($this->db->field_exists('empresa_id', 'vendas')) {
            $qb->where('empresa_id', empresa_ativa_id());
        }

        return $qb->order_by('idVendas', 'desc')->limit($limite, $offset)->get('vendas')->result();
    }

    public function contarOsDoCliente(int $id): int
    {
        $qb = $this->db->where('clientes_id', $id);
        if ($this->db->field_exists('empresa_id', 'os')) {
            $qb->where('empresa_id', empresa_ativa_id());
        }

        return (int) $qb->count_all_results('os');
    }

    public function contarVendasDoCliente(int $id): int
    {
        $qb = $this->db->where('clientes_id', $id);
        if ($this->db->field_exists('empresa_id', 'vendas')) {
            $qb->where('empresa_id', empresa_ativa_id());
        }

        return (int) $qb->count_all_results('vendas');
    }

    public function getOsByCliente($id)
    {
        $this->db->where('clientes_id', $id);
        if ($this->db->field_exists('empresa_id', 'os')) {
            $this->db->where('empresa_id', empresa_ativa_id());
        }
        $this->db->order_by('idOs', 'desc');
        $this->db->limit(10);

        return $this->db->get('os')->result();
    }

    /**
     * Retorna todas as OS vinculados ao cliente
     *
     * @param  int  $id
     * @return array
     */
    public function getAllOsByClient($id)
    {
        $this->db->where('clientes_id', $id);
        if ($this->db->field_exists('empresa_id', 'os')) {
            $this->db->where('empresa_id', empresa_ativa_id());
        }

        return $this->db->get('os')->result();
    }

    /**
     * Remover todas as OS por cliente
     *
     * @param  array  $os
     * @return bool
     */
    public function removeClientOs($os)
    {
        try {
            $empresaId = empresa_ativa_id();
            foreach ($os as $o) {
                $this->db->where('os_id', $o->idOs);
                $this->db->delete('servicos_os');

                $this->db->where('os_id', $o->idOs);
                $this->db->delete('produtos_os');

                $this->db->where('idOs', $o->idOs);
                if ($this->db->field_exists('empresa_id', 'os')) {
                    $this->db->where('empresa_id', $empresaId);
                }
                $this->db->delete('os');
            }
        } catch (Exception $e) {
            return false;
        }

        return true;
    }

    /**
     * Retorna todas as Vendas vinculados ao cliente
     *
     * @param  int  $id
     * @return array
     */
    public function getAllVendasByClient($id)
    {
        $this->db->where('clientes_id', $id);
        if ($this->db->field_exists('empresa_id', 'vendas')) {
            $this->db->where('empresa_id', empresa_ativa_id());
        }

        return $this->db->get('vendas')->result();
    }

    /**
     * Remover todas as Vendas por cliente
     *
     * @param  array  $vendas
     * @return bool
     */
    public function removeClientVendas($vendas)
    {
        try {
            $empresaId = empresa_ativa_id();
            foreach ($vendas as $v) {
                $this->db->where('vendas_id', $v->idVendas);
                $this->db->delete('itens_de_vendas');

                $this->db->where('idVendas', $v->idVendas);
                if ($this->db->field_exists('empresa_id', 'vendas')) {
                    $this->db->where('empresa_id', $empresaId);
                }
                $this->db->delete('vendas');
            }
        } catch (Exception $e) {
            return false;
        }

        return true;
    }

    /**
     * Verifica se o e-mail já existe na tabela de clientes
     *
     * @param  string  $email
     * @param  int     $id (opcional, para excluir o próprio cliente na edição)
     * @return bool
     */
    public function emailExists($email, $id = null)
    {
        $this->db->where('email', $email);
        $this->db->where('empresa_id', empresa_ativa_id());

        if ($id !== null) {
            $this->db->where('idClientes !=', $id);
        }

        $query = $this->db->get('clientes');

        return $query->num_rows() > 0;
    }

    /**
     * Verifica se o CPF/CNPJ já existe na tabela de clientes dentro da mesma empresa ativa
     *
     * @param  string   $documento
     * @param  int|null $id (opcional, para excluir o próprio cliente na edição)
     * @return bool
     */
    public function documentoExists($documento, $id = null)
    {
        $this->db->where('documento', $documento);
        $this->db->where('empresa_id', empresa_ativa_id());

        if ($id !== null) {
            $this->db->where('idClientes !=', $id);
        }

        $query = $this->db->get('clientes');

        return $query->num_rows() > 0;
    }

    /**
     * Busca o cadastro mais recente com senha definida em outra empresa
     * pelo e-mail ou CPF/CNPJ normalizado, ignorando valores vazios.
     * Prioriza correspondência por e-mail (identificador de login na Área do Cliente).
     */
    public function buscarReferenciaOutraEmpresa(?string $email, ?string $documento, ?int $empresaAtual = null): ?object
    {
        $email = trim((string) $email);
        $documento = trim((string) $documento);
        $docLimpo = (string) preg_replace('/[^A-Za-z0-9]/', '', $documento);

        if ($email === '' && $docLimpo === '') {
            return null;
        }

        $empresaAtual = $empresaAtual ?? empresa_ativa_id();
        $temEmpresaId = $this->db->field_exists('empresa_id', 'clientes');

        $consultar = function (callable $filtro) use ($empresaAtual, $temEmpresaId): ?object {
            $this->db->select('idClientes, empresa_id, email, documento, senha');
            $this->db->from('clientes');
            if ($temEmpresaId) {
                $this->db->where('empresa_id !=', $empresaAtual);
            }
            $this->db->where('senha !=', '');
            $this->db->where('senha IS NOT NULL', null, false);
            $filtro($this->db);
            $this->db->order_by('idClientes', 'desc');
            $this->db->limit(1);

            return $this->db->get()->row() ?: null;
        };

        if ($email !== '') {
            $porEmail = $consultar(static function ($db) use ($email): void {
                $db->where('email', $email);
            });
            if ($porEmail !== null) {
                return $porEmail;
            }
        }

        if ($docLimpo !== '') {
            return $consultar(static function ($db) use ($documento, $docLimpo): void {
                $db->group_start();
                if ($documento !== '') {
                    $db->where('documento', $documento);
                }
                if ($docLimpo !== $documento) {
                    $db->or_where('REPLACE(REPLACE(REPLACE(REPLACE(documento, ".", ""), "-", ""), "/", ""), " ", "") =', $docLimpo);
                }
                $db->group_end();
            });
        }

        return null;
    }
}
