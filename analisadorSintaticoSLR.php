<?php
/**
 * AnalisadorSintaticoSLR.php

 * Este arquivo implementa um analisador sintático SLR(1) (bottom-up).
 *
 * Pipeline do compilador (resumido):
 *   Código fonte -> Léxico (tokens) -> Parser SLR (shift/reduce) ->
 *   Semântico (tabela de símbolos) -> Gerador (Assembly MIPS/MARS)
 *
 * Nesta implementação:
 *  - A tabela ACTION decide: shift / reduce / accept
 *  - A tabela GOTO decide: transição de estado após reduzir um não-terminal
 *  - O parser mantém:
 *      * pilha de estados + símbolos (pilha)
 *      * pilha de tokens associados (pilhaTokens)
 *  - A cada REDUCE, disparamos:
 *      * processarSemantica()  -> validações (ex.: variável declarada?)
 *      * processarGeracao()    -> emite assembly via GeradorCodigoAssembly
 *
 * Gramática suportada (essência):
 *  - Declarações: int x; / char c; / bool b;
 *  - Lista de comandos: CMDS (zero ou mais comandos)
 *  - Atribuição: id = EXPR;
 *  - IF: if (COND) { CMDS }
 *  - Expressões com precedência: EXPR (+) TERM (*) FACT
 *  - Condições: > < >= <= == !=
 
 */

require_once __DIR__ . "/analisadorSemantico.php";     // Semantico (tabela de símbolos / validações)
require_once __DIR__ . "/GeradorCodigoAssembly.php";   // Gerador final (Assembly MIPS/MARS)

class AnalisadorSintaticoSLR {

   
    // Módulos do compilador
    private Semantico $semantico;              // Responsável por regras semânticas (ex.: variável declarada)
    private GeradorCodigoAssembly $gerador;    // Responsável por gerar o Assembly

   
    // Tabelas SLR
    private array $tabela_action = [];         // ACTION[estado][terminal] = shift/reduce/accept
    private array $tabela_goto   = [];         // GOTO[estado][nao-terminal] = novo_estado

   
    // Entrada do parser   
    private array $tokensOriginais = [];       // Tokens completos vindos do léxico (com lexema/linha/coluna)
    private array $simbolosParser  = [];       // Versão "normalizada" só com símbolos terminais da gramática (id, if, +, ...)

   
    // Estruturas do algoritmo SLR
    private array $pilha = [];                 // Pilha de estados e símbolos (intercalados)
    private array $pilhaTokens = [];           // Pilha paralela: guarda tokens reais para cada símbolo empilhado

    private int $indice = 0;                   // Cursor na lista de símbolos (lookahead do parser)
    private array $acoes  = [];                // Log das ações (shift/reduce/accept) para debug/relatório

    /**
     * Construtor:
     * - instancia Semantico e Gerador
     * - carrega as tabelas ACTION/GOTO
     */
    public function __construct() {
        $this->semantico = new Semantico();
        $this->gerador   = new GeradorCodigoAssembly();
        $this->inicializarTabelas();
    }

   
    // Getters (usados pela interface web)

    /** Retorna o módulo semântico (para mostrar tabela de símbolos, etc.) */
    public function getSemantico(): Semantico {
        return $this->semantico;
    }

    /** Retorna o gerador (debug ou inspeção interna) */
    public function getGerador(): GeradorCodigoAssembly {
        return $this->gerador;
    }

    /** Retorna o Assembly final já montado (texto copiável no MARS) */
    public function getAssembly(): string {
        return $this->gerador->build();
    }

   
    // Inicialização das tabelas SLR (ACTION/GOTO)
    /**
     * Carrega tabelas ACTION e GOTO.
     * Importante:
     *  - Os números de reduce (r1..r26) precisam bater com getReducao().
     *  - Qualquer alteração na gramática exige reconstruir as tabelas.
     */
    private function inicializarTabelas(): void {

        // TABELA ACTION    
        // Formato:
        //  ACTION[estado][terminal] = ['shift', N] | ['reduce', R] | ['accept']
        // Ex.: ACTION[0]['int'] = ['shift', 2]
        //      -> no estado 0, ao ver terminal "int", empilha e vai pro estado 2.
        $this->tabela_action = [
            0 => [
                'id'   => ['reduce', 3],  // DECLS -> ε (quando não começa com tipo)
                'if'   => ['reduce', 3],
                'int'  => ['shift', 2],
                'char' => ['shift', 1],
                'bool' => ['shift', 4],
                '$'    => ['reduce', 3],
            ],
            1 => ['id' => ['reduce', 6]],  // TIPO -> char
            2 => ['id' => ['reduce', 5]],  // TIPO -> int
            3 => ['$'  => ['accept']],     // PROG reconhecido e fim de entrada
            4 => ['id' => ['reduce', 7]],  // TIPO -> bool

            5 => [
                // Estado usado para continuar DECLS -> DECL DECLS (recursivo)
                'id'   => ['reduce', 3],
                'if'   => ['reduce', 3],
                'int'  => ['shift', 2],
                'char' => ['shift', 1],
                'bool' => ['shift', 4],
                '$'    => ['reduce', 3],
            ],

            6 => ['id' => ['shift', 9]],   // após reconhecer TIPO, espera id
            7 => [
                // Aqui já acabou declarações e começam comandos (ou nada)
                'id' => ['shift', 12],      // comando pode começar com id (atribuicao)
                'if' => ['shift', 11],      // ou if
                '}'  => ['reduce', 9],      // CMDS -> ε
                '$'  => ['reduce', 9],      // CMDS -> ε
            ],
            8 => [
                // DECLS reduzido, esperando entrar em PROG
                'id' => ['reduce', 2],
                'if' => ['reduce', 2],
                '$'  => ['reduce', 2],
            ],
            9  => [';' => ['shift', 16]],  // DECL -> TIPO id ;
            10 => [
                // Similar ao estado 7: dentro de lista de comandos
                'id' => ['shift', 12],
                'if' => ['shift', 11],
                '}'  => ['reduce', 9],
                '$'  => ['reduce', 9],
            ],
            11 => ['(' => ['shift', 18]],  // if ( ...
            12 => ['=' => ['shift', 19]],  // id = ...

            // Reduções de CMD / ATRIB / IF
            13 => ['id'=>['reduce',10],'if'=>['reduce',10],'}'=>['reduce',10],'$'=>['reduce',10]], // CMD -> ATRIB
            14 => ['id'=>['reduce',11],'if'=>['reduce',11],'}'=>['reduce',11],'$'=>['reduce',11]], // CMD -> IF
            15 => ['$' => ['reduce', 1]],  // PROG -> DECLS CMDS (fim)
            16 => [
                // após montar uma DECL completa
                'id'   => ['reduce', 4],
                'if'   => ['reduce', 4],
                'int'  => ['reduce', 4],
                'char' => ['reduce', 4],
                'bool' => ['reduce', 4],
                '$'    => ['reduce', 4],
            ],
            17 => ['}' => ['reduce', 8], '$' => ['reduce', 8]], // CMDS -> CMD CMDS

            // Início de expressão (FACT/TERM/EXPR) e COND
            18 => ['id'=>['shift',22],'('=>['shift',26],'const'=>['shift',20]],
            19 => ['id'=>['shift',22],'('=>['shift',26],'const'=>['shift',20]],

            // FACT -> const (reduce 25) em vários follow sets
            20 => [
                ')'  => ['reduce', 25],
                '+'  => ['reduce', 25],
                '*'  => ['reduce', 25],
                ';'  => ['reduce', 25],
                '>'  => ['reduce', 25],
                '<'  => ['reduce', 25],
                '>=' => ['reduce', 25],
                '<=' => ['reduce', 25],
                '==' => ['reduce', 25],
                '!=' => ['reduce', 25],
            ],

            21 => [')' => ['shift', 28]], // fecha condição no if (COND)

            // FACT -> id (reduce 24)
            22 => [
                ')'  => ['reduce', 24],
                '+'  => ['reduce', 24],
                '*'  => ['reduce', 24],
                ';'  => ['reduce', 24],
                '>'  => ['reduce', 24],
                '<'  => ['reduce', 24],
                '>=' => ['reduce', 24],
                '<=' => ['reduce', 24],
                '==' => ['reduce', 24],
                '!=' => ['reduce', 24],
            ],

            // TERM -> FACT (reduce 23)
            23 => [
                ')'  => ['reduce', 23],
                '+'  => ['reduce', 23],
                '*'  => ['reduce', 23],
                ';'  => ['reduce', 23],
                '>'  => ['reduce', 23],
                '<'  => ['reduce', 23],
                '>=' => ['reduce', 23],
                '<=' => ['reduce', 23],
                '==' => ['reduce', 23],
                '!=' => ['reduce', 23],
            ],

            // Estado após reconhecer EXPR (permite + ou comparações)
            24 => [
                '+'  => ['shift', 31],
                '>'  => ['shift', 35],
                '<'  => ['shift', 32],
                '>=' => ['shift', 34],
                '<=' => ['shift', 33],
                '==' => ['shift', 30],
                '!=' => ['shift', 29],
            ],

            // EXPR -> TERM (reduce 21) ou TERM * FACT (shift 36)
            25 => [
                ')'  => ['reduce', 21],
                '+'  => ['reduce', 21],
                '*'  => ['shift', 36],
                ';'  => ['reduce', 21],
                '>'  => ['reduce', 21],
                '<'  => ['reduce', 21],
                '>=' => ['reduce', 21],
                '<=' => ['reduce', 21],
                '==' => ['reduce', 21],
                '!=' => ['reduce', 21],
            ],

            // Fator entre parênteses
            26 => ['id'=>['shift',22],'('=>['shift',26],'const'=>['shift',20]],

            // Depois de montar EXPR em atribuição: pode ter + ou finalizar com ;
            27 => ['+' => ['shift', 31], ';' => ['shift', 38]],

            // Depois de fechar ')', espera '{' do if
            28 => ['{' => ['shift', 39]],

            // Estados após ler operador relacional, começam nova EXPR
            29 => ['id'=>['shift',22],'('=>['shift',26],'const'=>['shift',20]],
            30 => ['id'=>['shift',22],'('=>['shift',26],'const'=>['shift',20]],
            31 => ['id'=>['shift',22],'('=>['shift',26],'const'=>['shift',20]],
            32 => ['id'=>['shift',22],'('=>['shift',26],'const'=>['shift',20]],
            33 => ['id'=>['shift',22],'('=>['shift',26],'const'=>['shift',20]],
            34 => ['id'=>['shift',22],'('=>['shift',26],'const'=>['shift',20]],
            35 => ['id'=>['shift',22],'('=>['shift',26],'const'=>['shift',20]],
            36 => ['id'=>['shift',22],'('=>['shift',26],'const'=>['shift',20]],

            // Fecha parênteses de FACT -> ( EXPR )
            37 => [')' => ['shift', 48], '+' => ['shift', 31]],

            // ATRIB reconhecida completa
            38 => ['id'=>['reduce',12],'if'=>['reduce',12],'}'=>['reduce',12],'$'=>['reduce',12]],

            // Dentro do bloco do IF: começa CMDS
            39 => [
                'id' => ['shift', 12],
                'if' => ['shift', 11],
                '}'  => ['reduce', 9],
                '$'  => ['reduce', 9],
            ],

            // Reduções das condições (COND -> EXPR op EXPR)
            40 => [')' => ['reduce', 19], '+' => ['shift', 31]], // !=
            41 => [')' => ['reduce', 18], '+' => ['shift', 31]], // ==
            42 => [
                ')'  => ['reduce', 20],
                '+'  => ['reduce', 20],
                '*'  => ['shift', 36],
                ';'  => ['reduce', 20],
                '>'  => ['reduce', 20],
                '<'  => ['reduce', 20],
                '>=' => ['reduce', 20],
                '<=' => ['reduce', 20],
                '==' => ['reduce', 20],
                '!=' => ['reduce', 20],
            ],
            43 => [')' => ['reduce', 15], '+' => ['shift', 31]], // <
            44 => [')' => ['reduce', 17], '+' => ['shift', 31]], // <=
            45 => [')' => ['reduce', 16], '+' => ['shift', 31]], // >=
            46 => [')' => ['reduce', 14], '+' => ['shift', 31]], // >

            // TERM -> TERM * FACT (reduce 22)
            47 => [
                ')'  => ['reduce', 22],
                '+'  => ['reduce', 22],
                '*'  => ['reduce', 22],
                ';'  => ['reduce', 22],
                '>'  => ['reduce', 22],
                '<'  => ['reduce', 22],
                '>=' => ['reduce', 22],
                '<=' => ['reduce', 22],
                '==' => ['reduce', 22],
                '!=' => ['reduce', 22],
            ],

            // FACT -> ( EXPR ) (reduce 26)
            48 => [
                ')'  => ['reduce', 26],
                '+'  => ['reduce', 26],
                '*'  => ['reduce', 26],
                ';'  => ['reduce', 26],
                '>'  => ['reduce', 26],
                '<'  => ['reduce', 26],
                '>=' => ['reduce', 26],
                '<=' => ['reduce', 26],
                '==' => ['reduce', 26],
                '!=' => ['reduce', 26],
            ],

            // Fecha bloco do IF
            49 => ['}' => ['shift', 50]],
            50 => ['id'=>['reduce',13],'if'=>['reduce',13],'}'=>['reduce',13],'$'=>['reduce',13]],
        ];

        
        // TABELA GOTO
        
        // Formato:
        //  GOTO[estado][nao-terminal] = novo_estado
        //
        // Usada após uma redução: empilha o LHS e consulta qual estado ir.
        $this->tabela_goto = [
            0 => ['PROG'=>3,'DECLS'=>7,'DECL'=>5,'TIPO'=>6],
            5 => ['DECLS'=>8,'DECL'=>5,'TIPO'=>6],

            // Estados onde começa/continua CMDS
            7  => ['CMDS'=>15,'CMD'=>10,'ATRIB'=>13,'IF'=>14],
            10 => ['CMDS'=>17,'CMD'=>10,'ATRIB'=>13,'IF'=>14],

            // Expressões e condição
            18 => ['EXPR'=>24,'TERM'=>25,'FACT'=>23,'COND'=>21],
            19 => ['EXPR'=>27,'TERM'=>25,'FACT'=>23],
            26 => ['EXPR'=>37,'TERM'=>25,'FACT'=>23],

            // Após operador relacional: espera EXPR do lado direito
            29 => ['EXPR'=>40,'TERM'=>25,'FACT'=>23],
            30 => ['EXPR'=>41,'TERM'=>25,'FACT'=>23],
            31 => ['TERM'=>42,'FACT'=>23],
            32 => ['EXPR'=>43,'TERM'=>25,'FACT'=>23],
            33 => ['EXPR'=>44,'TERM'=>25,'FACT'=>23],
            34 => ['EXPR'=>45,'TERM'=>25,'FACT'=>23],
            35 => ['EXPR'=>46,'TERM'=>25,'FACT'=>23],
            36 => ['FACT'=>47],

            // Dentro do bloco do IF
            39 => ['CMDS'=>49,'CMD'=>10,'ATRIB'=>13,'IF'=>14],
        ];
    }

   
    // Conversão de tokens do léxico -> símbolos terminais da gramática
   
    /**
     * Recebe tokens do léxico (ex.: Token{tipo=INT, lexema="int"})
     * e traduz para a linguagem do parser (ex.: "int").
     *
     * Importante:
     *  - tokens fora da gramática atual são ignorados (default).
     *  - no final sempre adicionamos '$' como sentinela (EOF).
     */
    public function setTokensDoLexico(array $tokens): void {
        $this->tokensOriginais = array_values($tokens ?? []);
        $this->simbolosParser  = [];

        foreach ($this->tokensOriginais as $token) {
            $tipo = $token->getTipo();

            switch ($tipo) {
                case 'ID':         $this->simbolosParser[] = 'id';    break;
                case 'IF':         $this->simbolosParser[] = 'if';    break;
                case 'INT':        $this->simbolosParser[] = 'int';   break;
                case 'CHAR':       $this->simbolosParser[] = 'char';  break;
                case 'BOOL':       $this->simbolosParser[] = 'bool';  break;

                case 'CONST':
                case 'DECIMAL':    $this->simbolosParser[] = 'const'; break;

                case 'ATRIB':      $this->simbolosParser[] = '=';     break;
                case 'SOMA':       $this->simbolosParser[] = '+';     break;
                case 'MULT':       $this->simbolosParser[] = '*';     break;

                case 'AP':         $this->simbolosParser[] = '(';     break;
                case 'FP':         $this->simbolosParser[] = ')';     break;

                case 'INIBLOCO':   $this->simbolosParser[] = '{';     break;
                case 'FIMBLOCO':   $this->simbolosParser[] = '}';     break;

                case 'PV':         $this->simbolosParser[] = ';';     break;

                case 'MAIOR':        $this->simbolosParser[] = '>';   break;
                case 'MENOR':        $this->simbolosParser[] = '<';   break;
                case 'MAIORIGUAL':   $this->simbolosParser[] = '>=';  break;
                case 'MENORIGUAL':   $this->simbolosParser[] = '<=';  break;
                case 'IGUAL':        $this->simbolosParser[] = '==';  break;
                case 'DIFERENTE':    $this->simbolosParser[] = '!=';  break;

                default:
                    // Tokens não previstos pela gramática atual: ignore
                    break;
            }
        }

        // EOF do parser
        $this->simbolosParser[] = '$';
    }

   
    // Algoritmo principal SLR(1)
   
    /**
     * Executa o parse SLR:
     *  - Inicializa pilha com estado 0
     *  - Lê símbolo atual (lookahead) e consulta ACTION
     *  - Aplica shift/reduce/accept até terminar ou dar erro
     *
     * Retorna array (para interface):
     *  - success, message, actions, pilha, posicao ...
     */
    public function analisar(): array {

        // Pilha começa com estado 0.
        // Intercalamos: [estado, simbolo, estado, simbolo, estado...]
        $this->pilha = [0];

        // Pilha de tokens (paralela):
        // Também intercala [token, null, token, null, ...]
        // O null é só para “casar” com a estrutura intercalada da pilha.
        $this->pilhaTokens = [null];

        // Cursor no lookahead (símbolo atual)
        $this->indice = 0;

        // Log de ações limpinho a cada análise
        $this->acoes  = [];

        // Reinicia a geração e inicia main:
        $this->gerador->reset();
        $this->gerador->beginProgram();

        while (true) {
            // Estado topo (último inteiro da pilha)
            $estado  = end($this->pilha);

            // Símbolo lookahead (terminal atual)
            $simbolo = $this->simbolosParser[$this->indice] ?? '$';

            // Token completo correspondente (para semântica/geração)
            $tokenAtual = $this->tokensOriginais[$this->indice] ?? null;

            // Se não existe ação para (estado, simbolo), é ERRO sintático
            if (!isset($this->tabela_action[$estado][$simbolo])) {
                return [
                    'success' => false,
                    'message' => "Erro sintático: símbolo '$simbolo' não esperado no estado $estado",
                    'actions' => $this->acoes,
                    'pilha'   => $this->pilha,
                    'posicao' => $this->indice,
                ];
            }

            // Ação encontrada: shift/reduce/accept
            $acao = $this->tabela_action[$estado][$simbolo];

            // Log textual para depuração / relatório
            $this->acoes[] = "Estado $estado, Símbolo '$simbolo': {$acao[0]}" . (isset($acao[1]) ? " {$acao[1]}" : "");

            
            // SHIFT
            
            // Empilha (simbolo, novoEstado) e avança a entrada.
            if ($acao[0] === 'shift') {
                array_push($this->pilha, $simbolo, $acao[1]);
                array_push($this->pilhaTokens, $tokenAtual, null);

                $this->indice++;
                continue;
            }

            
            // REDUCE
            
            // Aplica produção rN:
            //  - desempilha |RHS| símbolos/estados
            //  - empilha LHS
            //  - consulta GOTO e empilha novo estado
            if ($acao[0] === 'reduce') {
                $num = (int)$acao[1];

                // Busca regra pelo número de redução
                $producao = $this->getReducao($num);

                if ($producao === null) {
                    return [
                        'success' => false,
                        'message' => "Redução inválida: r{$num}",
                        'actions' => $this->acoes,
                        'pilha'   => $this->pilha,
                    ];
                }

                // LHS = não-terminal, RHS = lista de símbolos
                [$lhs, $rhs] = $producao;
                $tamanho = count($rhs);

                
                // Captura tokens reais correspondentes ao RHS
                // (1 token a cada 2 posições por causa da pilha intercalada)
                
                $tokensProducao = [];
                for ($i = 0; $i < $tamanho; $i++) {
                    $idx = count($this->pilhaTokens) - ($tamanho - $i) * 2;
                    $tokensProducao[] = ($idx >= 0 && array_key_exists($idx, $this->pilhaTokens))
                        ? $this->pilhaTokens[$idx]
                        : null;
                }

                // Dispara semântica e geração (no momento da redução!)
                try {
                    $this->processarSemantica($num, $tokensProducao);
                    $this->processarGeracao($num, $tokensProducao);
                } catch (Exception $e) {
                    return [
                        'success' => false,
                        'message' => $e->getMessage(),
                        'actions' => $this->acoes,
                        'pilha'   => $this->pilha,
                    ];
                }

                
                // Desempilha RHS (cada símbolo ocupa 2 posições: simbolo+estado)
                // e também remove tokens equivalentes
                
                for ($i = 0; $i < $tamanho; $i++) {
                    array_pop($this->pilha);       // estado
                    array_pop($this->pilha);       // símbolo
                    array_pop($this->pilhaTokens); // null
                    array_pop($this->pilhaTokens); // token
                }

                // Estado após desempilhar
                $estadoTopo = end($this->pilha);

                // Consulta GOTO para o LHS
                if (!isset($this->tabela_goto[$estadoTopo][$lhs])) {
                    return [
                        'success' => false,
                        'message' => "Erro sintático: não há GOTO para '$lhs' no estado $estadoTopo",
                        'actions' => $this->acoes,
                        'pilha'   => $this->pilha,
                    ];
                }

                $novoEstado = $this->tabela_goto[$estadoTopo][$lhs];

                // Token sintético (às vezes precisamos preservar o TIPO, etc.)
                $tokenSint = $this->sintetizarToken($num, $tokensProducao);

                // Empilha LHS e o estado resultante
                array_push($this->pilha, $lhs, $novoEstado);
                array_push($this->pilhaTokens, $tokenSint, null);

                continue;
            }

            
            // ACCEPT
            
            // Aceita a entrada: finaliza assembly e retorna sucesso
            if ($acao[0] === 'accept') {
                $this->gerador->endProgram();
                return [
                    'success' => true,
                    'message' => "Código sintaticamente correto!",
                    'actions' => $this->acoes,
                ];
            }
        }
    }

   
    // Token sintético: usado para “carregar” informação útil entre reduções
   
    /**
     * Em gramáticas SLR, após reduzir, a pilha passa a ter um não-terminal.
     * Às vezes precisamos “carregar” um token real junto (ex.: TIPO) para
     * uma redução posterior (DECL -> TIPO id ;).
     */
    private function sintetizarToken(int $r, array $tokens) {
        switch ($r) {
            case 5: // TIPO -> int
            case 6: // TIPO -> char
            case 7: // TIPO -> bool
                return $tokens[0] ?? null;
            default:
                return null;
        }
    }

   
    // Semântica: validações mínimas
   
    /**
     * Regras básicas:
     *  - Ao reduzir DECL: instala variável na tabela de símbolos
     *  - Ao reduzir ATRIB: verifica se a variável existe
     */
    private function processarSemantica(int $r, array $tokens): void {
        switch ($r) {
            case 4: { // DECL -> TIPO id ;
                $tipoToken = $tokens[0] ?? null;
                $idToken   = $tokens[1] ?? null;
                if ($tipoToken && $idToken) {
                    $tipo = strtoupper($tipoToken->getTipo());
                    $var  = $idToken->getLexema();
                    $this->semantico->instalaVariavel($var, $tipo);
                }
                break;
            }

            case 12: { // ATRIB -> id = EXPR ;
                $idToken = $tokens[0] ?? null;
                if ($idToken) {
                    $var = $idToken->getLexema();
                    $this->semantico->verificaVariavelExistente($var);
                }
                break;
            }
        }
    }

   
    // Geração de código: eventos disparados no reduce
   
    /**
     * O parser NÃO gera assembly direto.
     * Ele apenas dispara eventos no gerador no momento certo (reduções).
     *
     * Exemplo:
     *  - FACT -> const  => pushConst()
     *  - TERM -> TERM * FACT => exprMul()
     *  - ATRIB -> id = EXPR ; => assignFromTopExpr()
     *  - COND -> EXPR > EXPR => beginIf('>')
     *  - IF -> ... { CMDS }  => endIf()
     */
    private function processarGeracao(int $r, array $tokens): void {
        switch ($r) {

            // DECL -> TIPO id ;
            case 4: {
                $tipoToken = $tokens[0] ?? null;
                $idToken   = $tokens[1] ?? null;
                if ($tipoToken && $idToken) {
                    $tipo = strtoupper($tipoToken->getTipo());
                    $var  = $idToken->getLexema();
                    $this->gerador->declareVar($var, $tipo);
                }
                break;
            }

            // FACT -> id
            case 24: {
                $idToken = $tokens[0] ?? null;
                if ($idToken) {
                    $this->gerador->pushVar($idToken->getLexema());
                }
                break;
            }

            // FACT -> const
            case 25: {
                $cToken = $tokens[0] ?? null;
                if ($cToken) {
                    $this->gerador->pushConstFromLexeme($cToken->getLexema());
                }
                break;
            }

            // TERM -> TERM * FACT
            case 22:
                $this->gerador->exprMul();
                break;

            // EXPR -> EXPR + TERM
            case 20:
                $this->gerador->exprAdd();
                break;

            // ATRIB -> id = EXPR ;
            case 12: {
                $idToken = $tokens[0] ?? null;
                if ($idToken) {
                    $this->gerador->assignFromTopExpr($idToken->getLexema());
                }
                break;
            }

            // COND -> EXPR op EXPR
            case 14: $this->gerador->beginIf('>');  break;
            case 15: $this->gerador->beginIf('<');  break;
            case 16: $this->gerador->beginIf('>='); break;
            case 17: $this->gerador->beginIf('<='); break;
            case 18: $this->gerador->beginIf('=='); break;
            case 19: $this->gerador->beginIf('!='); break;

            // IF -> if ( COND ) { CMDS }
            case 13:
                $this->gerador->endIf();
                break;
        }
    }

   
    // Mapeamento: número da redução -> produção (LHS -> RHS)
   
    /**
     * Cada reduce rN da tabela ACTION precisa existir aqui.
     * O parser usa esse mapa para saber quantos símbolos desempilhar e qual LHS
     * empilhar depois.
     */
    private function getReducao(int $n): ?array {
        $map = [
            1  => ['PROG',  ['DECLS', 'CMDS']],
            2  => ['DECLS', ['DECL', 'DECLS']],
            3  => ['DECLS', []],
            4  => ['DECL',  ['TIPO', 'id', ';']],
            5  => ['TIPO',  ['int']],
            6  => ['TIPO',  ['char']],
            7  => ['TIPO',  ['bool']],

            8  => ['CMDS',  ['CMD', 'CMDS']],
            9  => ['CMDS',  []],
            10 => ['CMD',   ['ATRIB']],
            11 => ['CMD',   ['IF']],

            12 => ['ATRIB', ['id', '=', 'EXPR', ';']],
            13 => ['IF',    ['if', '(', 'COND', ')', '{', 'CMDS', '}']],

            14 => ['COND',  ['EXPR', '>',  'EXPR']],
            15 => ['COND',  ['EXPR', '<',  'EXPR']],
            16 => ['COND',  ['EXPR', '>=', 'EXPR']],
            17 => ['COND',  ['EXPR', '<=', 'EXPR']],
            18 => ['COND',  ['EXPR', '==', 'EXPR']],
            19 => ['COND',  ['EXPR', '!=', 'EXPR']],

            20 => ['EXPR',  ['EXPR', '+', 'TERM']],
            21 => ['EXPR',  ['TERM']],

            22 => ['TERM',  ['TERM', '*', 'FACT']],
            23 => ['TERM',  ['FACT']],

            24 => ['FACT',  ['id']],
            25 => ['FACT',  ['const']],
            26 => ['FACT',  ['(', 'EXPR', ')']],
        ];

        return $map[$n] ?? null;
    }

   
    // Getters auxiliares para a interface
   
    public function getTerminals(): array {
        return ['id','if','int','char','bool','(',')','const','+','*','=','{','}',';','>','<','>=','<=','==','!=','$'];
    }

    public function getNonTerminals(): array {
        return ['PROG','DECLS','DECL','TIPO','CMDS','CMD','ATRIB','IF','EXPR','TERM','FACT','COND'];
    }

    public function getActionTable(): array { return $this->tabela_action; }
    public function getGotoTable(): array { return $this->tabela_goto; }

    /** Gramática (apenas para exibição no index) */
    public function getGramatica(): array {
        return [
            "1.  PROG  → DECLS CMDS",
            "2.  DECLS → DECL DECLS",
            "3.  DECLS → ε",
            "4.  DECL  → TIPO id ;",
            "5.  TIPO  → int",
            "6.  TIPO  → char",
            "7.  TIPO  → bool",
            "8.  CMDS  → CMD CMDS",
            "9.  CMDS  → ε",
            "10. CMD   → ATRIB",
            "11. CMD   → IF",
            "12. ATRIB → id = EXPR ;",
            "13. IF    → if ( COND ) { CMDS }",
            "14. COND  → EXPR >  EXPR",
            "15. COND  → EXPR <  EXPR",
            "16. COND  → EXPR >= EXPR",
            "17. COND  → EXPR <= EXPR",
            "18. COND  → EXPR == EXPR",
            "19. COND  → EXPR != EXPR",
            "20. EXPR  → EXPR + TERM",
            "21. EXPR  → TERM",
            "22. TERM  → TERM * FACT",
            "23. TERM  → FACT",
            "24. FACT  → id",
            "25. FACT  → const",
            "26. FACT  → ( EXPR )",
        ];
    }

    /** Log de ações do parser (para exibir na interface) */
    public function getAcoes(): array { return $this->acoes; }
}
